<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Analyzer;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\NodeAnalysisHook;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\CallableType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\NodeKind;
use PhpToken;

use function array_key_exists;
use function array_search;
use function count;
use function explode;
use function file_get_contents;
use function in_array;
use function is_file;
use function ltrim;
use function sprintf;
use function str_contains;
use function strtolower;
use function substr;

use const T_NAME_FULLY_QUALIFIED;
use const T_STRING;

/**
 * Checks `add_action()` and `add_filter()` callbacks, as phpstan-wordpress's HookCallbackRule does:
 * `$accepted_args` against the callback's parameter count (a callback with no parameters is fine
 * with the default of 1), and that an action callback returns nothing and a filter callback returns
 * a value.
 *
 * Like the original, a callback whose type isn't a single known callable is left alone, and so is a
 * function or method with no declared or documented return type (it is implicitly `mixed`). A
 * closure's return type is the one Mago infers from its body.
 *
 * @internal
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 * @mago-expect lint:too-many-methods
 */
final class HookCallbackRule implements NodeAnalysisHook
{
    public const PARAMETER_COUNT = 'hook-callback-parameter-count';

    public const ACTION_RETURN = 'action-callback-returns-value';

    public const FILTER_RETURN = 'filter-callback-missing-return';

    private const CALLBACK = 1;

    private const ACCEPTED_ARGS = 3;

    private const PARAMETERS = ['hook_name', 'callback', 'priority', 'accepted_args'];

    public function getTargets(): array
    {
        return [NodeKind::FunctionCall];
    }

    public function getRequirements(): array
    {
        return [
            FileAnalysisRequirement::ArgumentTypes,
            FileAnalysisRequirement::TargetSubtree,
            FileAnalysisRequirement::SourceText,
        ];
    }

    /**
     * The lowercased global function a call reaches: an aliased import (`use function add_action as
     * on;`) under its real name, and null for an unqualified call in a namespace that has a function
     * of that name (PHP falls back to the global one only if it doesn't).
     */
    public static function globalName(NodeAnalysisContext $context, CallExpression $call): ?string
    {
        $resolved = $context->source->getResolvedName($context->node);
        if (
            $resolved !== null
            && !$resolved->imported
            && str_contains($resolved->name, '\\')
            && $context->codebase->functionExists($resolved->name)
        ) {
            return null;
        }
        $written = $resolved !== null && $resolved->imported ? $resolved->name : $call->getName($context->source);

        return strtolower(ltrim((string) $written, '\\'));
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        $name = self::globalName($context, $call);
        if ($name !== 'add_action' && $name !== 'add_filter') {
            return;
        }

        $types = self::argumentTypes($call, $context->argumentTypes);
        $callback = $types[self::CALLBACK] ?? null;
        $signature = $callback === null ? null : self::signature($callback, $context->codebase);
        if ($signature === null) {
            return;
        }

        [$required, $total, $variadic, $return] = $signature;
        $message = $name === 'add_action' ? self::actionReturn($return) : self::filterReturn($return);
        if ($message !== null) {
            $code = $name === 'add_action' ? self::ACTION_RETURN : self::FILTER_RETURN;
            $context->report(Level::Error, $code, Issue::new($message, $context->node->span));

            return;
        }

        $accepted = array_key_exists(self::ACCEPTED_ARGS, $types) ? $types[self::ACCEPTED_ARGS]?->getLiteralInt() : 1;
        if ($accepted === null || self::acceptsCount($accepted, $required, $total, $variadic)) {
            return;
        }

        $context->report(
            Level::Error,
            self::PARAMETER_COUNT,
            Issue::new(self::countMessage($accepted, $required, $total, $variadic), $context->node->span),
        );
    }

    /**
     * The argument types by `add_filter()` parameter position, named arguments included. Empty when
     * an argument is unpacked, since its positions are unknown.
     *
     * @param list<Type|null> $sourceOrder
     * @return array<int, Type|null>
     */
    private static function argumentTypes(CallExpression $call, array $sourceOrder): array
    {
        $types = [];
        $position = 0;
        foreach ($call->arguments as $index => $argument) {
            if ($argument->unpacked) {
                return [];
            }

            $parameter = $argument->name === null ? $position++ : array_search($argument->name, self::PARAMETERS, true);
            if ($parameter !== false) {
                $types[$parameter] = $sourceOrder[$index] ?? null;
            }
        }

        return $types;
    }

    /**
     * Required and total parameter counts, whether it is variadic, and the return type (null when
     * implicitly mixed), of the one callable a callback type names.
     *
     * @return null|array{int, int, bool, null|Type}
     */
    private static function signature(Type $callback, Codebase $codebase): ?array
    {
        if (count($callback->atomicTypes) !== 1) {
            return null;
        }

        $atomic = $callback->atomicTypes[0];
        if ($atomic instanceof CallableType) {
            $signature = $atomic->signature;
            if ($signature === null) {
                return null;
            }

            $required = 0;
            $variadic = false;
            foreach ($signature->parameters as $parameter) {
                $variadic = $variadic || $parameter->variadic;
                $required += $parameter->hasDefault || $parameter->variadic ? 0 : 1;
            }

            // A plain `callable`, or a closure returning an untyped call, returns an implicit mixed. An
            // arrow function returning a void call (`fn () => $this->flush()`) is `null` here and `void`
            // to PHPStan. ponytail: so `null` is skipped too, which also lets an explicit `return null` by.
            $return = $signature->returnType;
            $implicit = $return === null || self::isMixed($return) || self::is($return, SimpleAtomicTypeKind::Null);

            return [$required, count($signature->parameters), $variadic, $implicit ? null : $return];
        }

        $function = match (true) {
            $atomic instanceof NamedObjectType => $codebase->getDeclaringMethod($atomic->name, '__invoke'),
            $atomic instanceof ListType, $atomic instanceof KeyedArrayType => self::arrayCallable($callback, $codebase),
            default => self::stringCallable($callback->getLiteralString(), $codebase),
        };

        return $function === null ? null : self::metadataSignature($function, $codebase);
    }

    private static function stringCallable(?string $name, Codebase $codebase): ?FunctionLikeMetadata
    {
        if ($name === null) {
            return null;
        }

        if (str_contains($name, '::')) {
            [$class, $method] = explode('::', $name, 2);

            return $codebase->getDeclaringMethod(ltrim($class, '\\'), $method);
        }

        return $codebase->getFunction(ltrim($name, '\\'));
    }

    /** `[$object, 'method']` or `[Foo::class, 'method']` with both elements known. */
    private static function arrayCallable(Type $callback, Codebase $codebase): ?FunctionLikeMetadata
    {
        $atomic = $callback->atomicTypes[0];
        $elements = match (true) {
            $atomic instanceof ListType => $atomic->knownElements,
            $atomic instanceof KeyedArrayType => $atomic->knownItems,
            default => null,
        };
        if ($elements === null || count($elements) !== 2) {
            return null;
        }

        $target = $elements[0]->type;
        $method = $elements[1]->type->getLiteralString();
        $class = $target->getLiteralClassString() ?? $target->getLiteralString();
        if (
            $class === null
            && count($target->atomicTypes) === 1
            && $target->atomicTypes[0] instanceof NamedObjectType
        ) {
            $class = $target->atomicTypes[0]->name;
        }

        return $class === null || $method === null ? null : $codebase->getDeclaringMethod(ltrim($class, '\\'), $method);
    }

    /** @return array{int, int, bool, null|Type} */
    private static function metadataSignature(FunctionLikeMetadata $function, Codebase $codebase): array
    {
        $required = 0;
        // PHPStan counts a function that reads func_get_args() as variadic.
        $variadic = self::callsFuncGetArgs($function);
        foreach ($function->parameters as $parameter) {
            $optional = $parameter->flags->contains(MetadataFlags::HAS_DEFAULT);
            $isVariadic = $parameter->flags->contains(MetadataFlags::VARIADIC);
            $variadic = $variadic || $isVariadic;
            $required += $optional || $isVariadic ? 0 : 1;
        }

        return [$required, count($function->parameters), $variadic, self::returnType($function, $codebase)];
    }

    /**
     * The declared or documented return type, inherited from the parent class's method when an
     * override declares none (as PHPStan inherits a `@return`); null when implicitly mixed.
     */
    private static function returnType(FunctionLikeMetadata $function, Codebase $codebase): ?Type
    {
        $method = $function->identifier->name;
        for ($depth = 0; $depth < 20; $depth++) {
            $return = $function->returnType;
            if ($return !== null && !$return->inferred) {
                return $return->type;
            }

            $class = $function->identifier->class;
            $parent = $class === null ? null : $codebase->getClass($class)?->directParentClass;
            $function = $parent === null ? null : $codebase->getDeclaringMethod($parent, $method);
            if ($function === null) {
                return null;
            }
        }

        return null;
    }

    private static function callsFuncGetArgs(FunctionLikeMetadata $function): bool
    {
        $file = $function->location->file;
        $source = $file !== null && is_file($file) ? file_get_contents($file) : false;
        if ($source === false) {
            return false;
        }

        $span = $function->location->span;
        $body = substr($source, $span->start, $span->end - $span->start);
        if (!str_contains(strtolower($body), 'func_get_args')) {
            return false;
        }

        // A call, not a mention in a comment or string.
        foreach (PhpToken::tokenize('<?php ' . $body) as $token) {
            if (
                $token->is([T_STRING, T_NAME_FULLY_QUALIFIED])
                && strtolower(ltrim($token->text, '\\')) === 'func_get_args'
            ) {
                return true;
            }
        }

        return false;
    }

    private static function actionReturn(?Type $return): ?string
    {
        // A missing return type is implicitly mixed: Mago's own checks cover it.
        if ($return === null || self::is($return, SimpleAtomicTypeKind::Void, SimpleAtomicTypeKind::Never)) {
            return null;
        }

        return sprintf('Action callback returns %s but should not return anything.', (string) $return);
    }

    private static function filterReturn(?Type $return): ?string
    {
        if ($return === null || self::isMixed($return)) {
            return null;
        }

        // ponytail: every `never` counts as declared; an inferred one (a closure that always exits) is rare.
        return self::is($return, SimpleAtomicTypeKind::Void, SimpleAtomicTypeKind::Never)
            ? 'Filter callback return statement is missing.'
            : null;
    }

    private static function isMixed(Type $type): bool
    {
        return count($type->atomicTypes) === 1 && $type->atomicTypes[0] instanceof MixedType;
    }

    private static function is(Type $type, SimpleAtomicTypeKind ...$kinds): bool
    {
        return (
            count($type->atomicTypes) === 1
            && $type->atomicTypes[0] instanceof SimpleAtomicType
            && in_array($type->atomicTypes[0]->kind, $kinds, true)
        );
    }

    private static function acceptsCount(int $accepted, int $required, int $total, bool $variadic): bool
    {
        return (
            $accepted >= $required
            && ($accepted <= $total || $variadic)
            // No parameters is fine with the default of 1.
            || $required === 0
            && $accepted === 1
        );
    }

    private static function countMessage(int $accepted, int $required, int $total, bool $variadic): string
    {
        if ($variadic) {
            return sprintf(
                'Callback expects at least %d parameter%s, $accepted_args is set to %d.',
                $required,
                $required === 1 ? '' : 's',
                $accepted,
            );
        }

        $expected = $required === $total ? (string) $required : "$required-$total";

        return sprintf(
            'Callback expects %s parameter%s, $accepted_args is set to %d.',
            $expected,
            $expected === '1' ? '' : 's',
            $accepted,
        );
    }
}
