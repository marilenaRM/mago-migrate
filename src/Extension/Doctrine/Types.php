<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\ClassLikeStringType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ArrayKeyKind;
use Mago\Sdk\Analyzer\Type\MixedType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\ScalarType;
use Mago\Sdk\Analyzer\Type\ScalarTypeKind;
use Mago\Sdk\Analyzer\Type\SimpleAtomicType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Analyzer\Type\StringCasing;
use Mago\Sdk\Analyzer\Type\StringLiteralKind;
use Mago\Sdk\Analyzer\Type\StringType;

/**
 * Mago's types, built and taken apart.
 */
final class Types
{
    /**
     * @param list<AtomicType> $atomics
     */
    public static function of(array $atomics): Type
    {
        return [] === $atomics ? Type::never() : Type::fromAtomics(...$atomics);
    }

    public static function without(Type $type, SimpleAtomicTypeKind $kind): Type
    {
        return self::of(array_values(array_filter($type->atomicTypes, static fn (AtomicType $atomic): bool => !$atomic instanceof SimpleAtomicType || $kind !== $atomic->kind)));
    }

    public static function nullable(Type $type): Type
    {
        return Type::union($type, Type::null());
    }

    public static function isMixed(Type $type): bool
    {
        return $type->atomicTypes[0] instanceof MixedType;
    }

    public static function isNever(Type $type): bool
    {
        $atomic = $type->atomicTypes[0];

        return $atomic instanceof SimpleAtomicType && SimpleAtomicTypeKind::Never === $atomic->kind;
    }

    public static function arrayKey(): Type
    {
        return Type::fromAtomic(new ScalarType(ScalarTypeKind::ArrayKey));
    }

    public static function numericString(): Type
    {
        return Type::fromAtomic(new ScalarType(ScalarTypeKind::String, new StringType(StringLiteralKind::General, null, true, false, true, false, StringCasing::Unspecified)));
    }

    /**
     * @return list<string> the classes of the objects the type names
     */
    public static function classes(Type $type): array
    {
        $classes = [];
        foreach ($type->atomicTypes as $atomic) {
            if ($atomic instanceof NamedObjectType) {
                $classes[] = $atomic->name;
            }
        }

        return array_values(array_unique($classes));
    }

    /**
     * @return list<string>|null the classes a class-string may name; null when it may name others
     */
    public static function namedClasses(Type $type): ?array
    {
        $classes = [];
        foreach ($type->atomicTypes as $atomic) {
            $string = $atomic instanceof ScalarType ? $atomic->refinement : null;
            $class = match (true) {
                $string instanceof ClassLikeStringType => $string->literal ?? ($string->constraint instanceof NamedObjectType ? $string->constraint->name : null),
                $string instanceof StringType => $string->literalValue,
                default => null,
            };
            if (null === $class || '' === $class) {
                return null;
            }
            $classes[] = $class;
        }

        return array_values(array_unique($classes));
    }

    /**
     * @return list<string> the values of a type made of literal strings; none when it is not
     */
    public static function literalStrings(Type $type): array
    {
        $strings = [];
        foreach ($type->atomicTypes as $atomic) {
            $string = $atomic instanceof ScalarType ? $atomic->refinement : null;
            if (!$string instanceof StringType || null === $string->literalValue) {
                return [];
            }
            $strings[] = $string->literalValue;
        }

        return $strings;
    }

    /**
     * @return list<string> the string keys the type's array shapes name
     */
    public static function stringKeys(Type $type): array
    {
        $keys = [];
        foreach ($type->atomicTypes as $atomic) {
            foreach ($atomic instanceof KeyedArrayType ? $atomic->knownItems ?? [] : [] as $item) {
                if (ArrayKeyKind::String === $item->key->kind) {
                    $keys[] = (string) $item->key->value;
                }
            }
        }

        return array_values(array_unique($keys));
    }
}
