<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Analyzer;

use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\NodeAnalysisHook;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallArgument;
use Mago\Sdk\Syntax\CallExpression;
use Mago\Sdk\Syntax\NodeKind;

use function array_filter;
use function count;
use function end;
use function in_array;
use function is_array;
use function ltrim;
use function preg_match_all;
use function preg_replace;
use function rtrim;
use function sprintf;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strpos;
use function strrpos;
use function substr;
use function token_get_all;
use function trim;

/**
 * Checks the docblock before `apply_filters()` and `do_action()`, as phpstan-wordpress's HookDocsRule
 * does: one `@param` tag per argument after the hook name, and every tag parseable with a name other
 * than `$this`. Its third check, each tag's type against the argument's, is not ported: the SDK has
 * no docblock type parser.
 *
 * The docblock is the one PHP-Parser attaches to the first node on the call's line, so a docblock
 * whose next code is on that line.
 *
 * @internal
 * @mago-expect lint:cyclomatic-complexity
 */
final class HookDocsRule implements NodeAnalysisHook
{
    public const PARAM_COUNT = 'hook-docs-param-count';

    public const PARAM_SYNTAX = 'hook-docs-param-syntax';

    /**
     * A tag phpstan/phpdoc-parser reads as a `@param`: a type (brackets balanced, no space outside
     * them except around `|`, `&` and a callable's `:`), then the name, optionally by reference or
     * variadic. A type may start with a literal (`0|1`, `'yes'|'no'`).
     */
    private const TAG =
        '/^[\s\/*]*@param\s+(?=[A-Za-z_\\\\?(\x80-\xff0-9\x27"-])((?:[^\s()<>{}\[\]]|\s*[|&:]\s*|(?<b>[(<{\[](?:[^()<>{}\[\]]|(?&b))*[)>}\]]))+)'
            . '\s+&?\s*(?:\.\.\.\s*)?\$(?<name>[A-Za-z_\x80-\xff][\w\x80-\xff]*)/m';

    public function getTargets(): array
    {
        return [NodeKind::FunctionCall];
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::SourceText];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $call = CallExpression::fromNode($context->source, $context->node);
        if (!in_array(HookCallbackRule::globalName($context, $call), ['apply_filters', 'do_action'], true)) {
            return;
        }

        $doc = self::docBlock($context->source->contents, $context->node->span->start);
        $tags = $doc === null ? 0 : (int) preg_match_all('/\*\s+@param\s/', $doc);
        if ($doc === null || $tags === 0) {
            return;
        }

        // An unpacked argument passes an unknown number of values.
        if (array_filter($call->arguments, static fn(CallArgument $argument): bool => $argument->unpacked) !== []) {
            return;
        }

        $arguments = count($call->arguments) - 1;
        if ($tags !== $arguments) {
            $context->report(
                Level::Error,
                self::PARAM_COUNT,
                Issue::new(sprintf('Expected %1$d @param tags, found %2$d.', $arguments, $tags), $context->node->span),
            );

            return;
        }

        // PHPStan keys the parsed tags by name, dropping unparseable ones and those named $this.
        $matches = [];
        preg_match_all(self::TAG, $doc, $matches);
        $names = [];
        foreach ($matches['name'] as $name) {
            if ($name !== 'this') {
                $names[$name] = true;
            }
        }

        if (count($names) === $arguments) {
            return;
        }

        $namedThis = str_contains($doc, ' $this') && self::passesThis($context, $call);
        $context->report(
            Level::Error,
            self::PARAM_SYNTAX,
            Issue::new(
                $namedThis
                    ? '@param tag must not be named $this. Choose a descriptive alias, for example $instance.'
                    : 'One or more @param tags has an invalid name or invalid syntax.',
                $context->node->span,
            ),
        );
    }

    /**
     * The docblock PHP-Parser attaches to a statement, argument or array item that starts on the line
     * of $offset (comments may follow it), or null.
     */
    private static function docBlock(string $contents, int $offset): ?string
    {
        $before = substr($contents, 0, $offset);
        $start = strrpos($before, '/**');
        $end = $start === false ? false : strpos($before, '*/', $start + 3);
        if ($start === false || $end === false) {
            return null;
        }

        // The code after it, past whitespace and comments, is on the call's line.
        $rest = (string) preg_replace(
            '~\G(?:\s+|//[^\n]*|#[^\n]*|/\*.*?\*/)*~s',
            '',
            substr($before, $end + 2),
            limit: 1,
        );
        $newline = strrpos($before, "\n");
        if (($offset - strlen($rest)) < ($newline === false ? 0 : $newline + 1)) {
            return null;
        }

        // A docblock between operands (`&& /** ... */ f()`) is attached to nothing: the code before it,
        // past comments, ends a statement or opens a block, argument list or array.
        $previous = rtrim(substr($before, 0, $start));
        while (true) {
            $newline = strrpos($previous, "\n");
            $line = ltrim(substr($previous, $newline === false ? 0 : $newline + 1));
            $opener = str_ends_with($previous, '*/') ? strrpos($previous, '/*') : false;
            // A `//` or `#` comment ending the line, alone or after code.
            $tokens = token_get_all("<?php {$line}");
            $last = end($tokens);
            if (is_array($last) && $last[0] === T_COMMENT && !str_starts_with($last[1], '/*')) {
                $previous = rtrim(substr($previous, 0, -strlen($last[1])));
            } elseif ($opener !== false) {
                $previous = rtrim(substr($previous, 0, $opener));
            } else {
                break;
            }
        }

        return $previous === '' || str_ends_with($previous, '<?php') || str_contains(';{}:,([>', $previous[-1])
            ? substr($before, $start, $end + 2 - $start)
            : null;
    }

    private static function passesThis(NodeAnalysisContext $context, CallExpression $call): bool
    {
        foreach ($call->arguments as $argument) {
            if (trim($context->source->getText($argument->value)) === '$this') {
                return true;
            }
        }

        return false;
    }
}
