<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AnyObjectType;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\ClassLikeStringType;
use Mago\Sdk\Analyzer\Type\EnumType;
use Mago\Sdk\Analyzer\Type\GenericParameterType;
use Mago\Sdk\Analyzer\Type\IterableType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ObjectWithMethodType;
use Mago\Sdk\Analyzer\Type\ObjectWithPropertyType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\StringType;

final class Types
{
    /** Whether the type may be an object of a class it does not name. */
    public static function isUntyped(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomic) {
            if ($atomic instanceof MixedType || $atomic instanceof AnyObjectType || $atomic instanceof ObjectWithMethodType || $atomic instanceof ObjectWithPropertyType
                || ($atomic instanceof GenericParameterType && self::isUntyped($atomic->constraint))
                || ($atomic instanceof ScalarType && $atomic->refinement instanceof ClassLikeStringType && null === $atomic->refinement->literal && null === $atomic->refinement->constraint)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the type may be the name of any class: `$class::member` on a string Mago does not know. */
    public static function isAnyName(Type $type): bool
    {
        foreach ($type->atomicTypes as $atomic) {
            if ($atomic instanceof ScalarType && \in_array($atomic->kind, [ScalarTypeKind::String, ScalarTypeKind::Scalar, ScalarTypeKind::ArrayKey], true) && null === self::literal($atomic)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> every class the type names, in its arrays and its type parameters too
     */
    public static function classes(Type $type): array
    {
        $classes = [];
        foreach ($type->atomicTypes as $atomic) {
            $classes = [...$classes, ...self::classesOf($atomic)];
        }

        return array_values(array_unique($classes));
    }

    /**
     * @return list<string> every literal string and class name in the type, the keys and values of its arrays too
     */
    public static function strings(Type $type): array
    {
        $strings = [];
        foreach ($type->atomicTypes as $atomic) {
            if ($atomic instanceof ScalarType) {
                $value = self::literal($atomic);
                $strings = null === $value ? $strings : [...$strings, $value];
            } elseif ($atomic instanceof KeyedArrayType) {
                foreach ($atomic->knownItems ?? [] as $item) {
                    $strings = [...$strings, (string) $item->key->value, ...self::strings($item->type)];
                }
            } elseif ($atomic instanceof ListType) {
                foreach ($atomic->knownElements ?? [] as $element) {
                    $strings = [...$strings, ...self::strings($element->type)];
                }
                $strings = [...$strings, ...self::strings($atomic->elementType)];
            }
        }

        return array_values(array_unique($strings));
    }

    /** The type of an entry of an array shape. */
    public static function entry(Type $type, string $key): ?Type
    {
        foreach ($type->atomicTypes as $atomic) {
            foreach ($atomic instanceof KeyedArrayType ? $atomic->knownItems ?? [] : [] as $item) {
                if ($key === $item->key->value) {
                    return $item->type;
                }
            }
        }

        return null;
    }

    private static function literal(ScalarType $type): ?string
    {
        return match (true) {
            $type->refinement instanceof ClassLikeStringType => $type->refinement->literal,
            $type->refinement instanceof StringType => $type->refinement->literalValue,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private static function classesOf(AtomicType $atomic): array
    {
        $nested = match (true) {
            $atomic instanceof NamedObjectType => $atomic->parameters ?? [],
            $atomic instanceof KeyedArrayType => [...array_map(static fn ($item): Type => $item->type, $atomic->knownItems ?? []), ...array_filter([$atomic->valueType])],
            $atomic instanceof ListType => [$atomic->elementType, ...array_map(static fn ($element): Type => $element->type, $atomic->knownElements ?? [])],
            $atomic instanceof IterableType => [$atomic->keyType, $atomic->valueType],
            $atomic instanceof GenericParameterType => [$atomic->constraint],
            default => [],
        };
        $classes = match (true) {
            $atomic instanceof NamedObjectType, $atomic instanceof EnumType => [$atomic->name],
            default => [],
        };
        if ($atomic instanceof NamedObjectType || $atomic instanceof IterableType || $atomic instanceof GenericParameterType) {
            foreach ($atomic->intersections ?? [] as $intersection) {
                $classes = [...$classes, ...self::classesOf($intersection)];
            }
        }

        return array_merge($classes, ...array_map(self::classes(...), $nested));
    }
}
