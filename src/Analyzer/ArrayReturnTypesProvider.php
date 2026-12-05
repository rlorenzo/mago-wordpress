<?php

declare(strict_types=1);

namespace Rlorenzo\MagoWordPress\Analyzer;

use Mago\Sdk\Analyzer\FunctionReturnTypeProvider;
use Mago\Sdk\Analyzer\FunctionTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ArrayItem;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListElement;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\ScalarType;

use function array_map;
use function count;

/**
 * Return types for `esc_sql()` and `shortcode_atts()`, as phpstan-wordpress's EscSql and ShortcodeAtts
 * extensions give them (`wp_parse_args()` is WpParseArgsProvider). The stubs already type the others
 * (wp_parse_url, wp_slash, trailingslashit, stripslashes_from_strings_only, ...).
 *
 * - `esc_sql()` keeps the argument's shape: scalars become strings, arrays keep their keys.
 * - `shortcode_atts()` keeps the defaults' keys; each value may also be a string from the shortcode.
 *
 * Not ported: `shortcode_atts()` with attributes of a known shape (phpstan-wordpress merges the two
 * shapes).
 *
 * @internal
 * @mago-expect lint:cyclomatic-complexity
 * @mago-expect lint:kan-defect
 */
final class ArrayReturnTypesProvider implements FunctionReturnTypeProvider
{
    public function getTargets(): array
    {
        return [
            FunctionTarget::exact('esc_sql'),
            FunctionTarget::exact('shortcode_atts'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $invocation = $context->invocation;
        foreach ($invocation->arguments as $argument) {
            if ($argument->unpacked) {
                return null;
            }
        }

        return match ($invocation->name) {
            'esc_sql' => self::escSql($invocation->getArgument(0, 'data')?->type),
            'shortcode_atts' => self::shortcodeAtts($invocation->getArgument(0, 'pairs')?->type),
            default => null,
        };
    }

    private static function escSql(?Type $type): ?Type
    {
        if ($type === null || self::hasMixed($type)) {
            return null;
        }

        return self::map($type, static fn(AtomicType $atomic): AtomicType => match (true) {
            $atomic instanceof ScalarType => Type::string()->atomicTypes[0],
            $atomic instanceof KeyedArrayType, $atomic instanceof ListType => self::mapValues(
                $atomic,
                static fn(Type $value): Type => (
                    self::escSql($value) ?? Type::union(Type::string(), Type::array(Type::mixed(), Type::mixed()))
                ),
            ),
            // esc_sql() returns '' for anything that is neither scalar nor array.
            default => Type::literalString('')->atomicTypes[0],
        });
    }

    private static function shortcodeAtts(?Type $pairs): ?Type
    {
        if ($pairs === null) {
            return null;
        }
        $atomics = [];
        foreach ($pairs->atomicTypes as $atomic) {
            if (!$atomic instanceof KeyedArrayType && !$atomic instanceof ListType) {
                return null;
            }
            $atomics[] = self::mapValues($atomic, static fn(Type $value): Type => Type::union($value, Type::string()));
        }

        return $atomics === [] ? null : Type::fromAtomics(...$atomics);
    }

    /**
     * @param callable(AtomicType): AtomicType $map
     */
    private static function map(Type $type, callable $map): Type
    {
        return Type::fromAtomics(...array_map($map, $type->atomicTypes));
    }

    /**
     * @param callable(Type): Type $map
     */
    private static function mapValues(KeyedArrayType|ListType $array, callable $map): AtomicType
    {
        if ($array instanceof ListType) {
            return new ListType(
                $map($array->elementType),
                $array->knownElements === null
                    ? null
                    : array_map(
                        static fn(ListElement $element): ListElement => new ListElement(
                            $element->index,
                            $element->optional,
                            $map($element->type),
                        ),
                        $array->knownElements,
                    ),
                $array->knownCount,
                $array->nonEmpty,
            );
        }

        return new KeyedArrayType(
            $array->knownItems === null
                ? null
                : array_map(
                    static fn(ArrayItem $item): ArrayItem => new ArrayItem(
                        $item->key,
                        $item->optional,
                        $map($item->type),
                    ),
                    $array->knownItems,
                ),
            $array->keyType,
            $array->valueType === null ? null : $map($array->valueType),
            $array->nonEmpty,
        );
    }

    public static function single(?Type $type): ?AtomicType
    {
        return $type !== null && count($type->atomicTypes) === 1 ? $type->atomicTypes[0] : null;
    }

    private static function hasMixed(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomic) {
            if ($atomic instanceof MixedType) {
                return true;
            }
        }

        return false;
    }
}
