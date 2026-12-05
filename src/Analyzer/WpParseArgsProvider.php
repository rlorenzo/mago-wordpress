<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Analyzer;

use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;

use function array_map;
use function array_values;
use function serialize;

/**
 * `wp_parse_args()` with array arguments returns them merged over array defaults, as array_merge()
 * does, the way phpstan-wordpress's WpParseArgs extension types it.
 *
 * Not ported: arguments that are an object or a query string, and integer keys (renumbered).
 *
 * @internal
 * @mago-expect lint:cyclomatic-complexity
 */
final class WpParseArgsProvider implements FunctionReturnTypeProvider
{
    public function getTargets(): array
    {
        return [FunctionTarget::exact('wp_parse_args')];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        foreach ($invocation->arguments as $argument) {
            if ($argument->unpacked) {
                return null;
            }
        }

        return self::returnType(
            $invocation->getArgument(0, 'args')?->type,
            $invocation->getArgument(1, 'defaults')?->type,
        );
    }

    private static function returnType(?Type $args, ?Type $defaults): ?Type
    {
        $args = ArrayReturnTypesProvider::single($args);
        if (!$args instanceof KeyedArrayType || self::hasIntegerKey($args)) {
            return null;
        }
        if ($defaults === null) {
            return Type::fromAtomic($args);
        }
        $defaults = ArrayReturnTypesProvider::single($defaults);
        if (
            !$defaults instanceof KeyedArrayType
            || $defaults->knownItems === null
            || $defaults->keyType !== null
            || self::hasIntegerKey($defaults)
        ) {
            return null;
        }

        $items = [];
        foreach ($defaults->knownItems as $item) {
            $items[serialize($item->key->value)] = $item;
        }
        foreach ($args->knownItems ?? [] as $item) {
            $default = $items[serialize($item->key->value)] ?? null;
            $items[serialize($item->key->value)] = $item->optional && $default !== null
                ? new ArrayItem($item->key, $default->optional, Type::union($default->type, $item->type))
                : $item;
        }
        if ($args->valueType !== null) {
            // Keys the arguments may have but don't name can replace any default.
            $items = array_map(
                static fn(ArrayItem $item): ArrayItem => new ArrayItem(
                    $item->key,
                    $item->optional,
                    Type::union($item->type, $args->valueType),
                ),
                $items,
            );
        }

        return Type::fromAtomic(
            new KeyedArrayType(
                array_values($items),
                $args->keyType,
                $args->valueType,
                $defaults->nonEmpty || $args->nonEmpty,
            ),
        );
    }

    private static function hasIntegerKey(KeyedArrayType $array): bool
    {
        foreach ($array->knownItems ?? [] as $item) {
            if ($item->key->kind !== ArrayKeyKind::String) {
                return true;
            }
        }

        return false;
    }
}
