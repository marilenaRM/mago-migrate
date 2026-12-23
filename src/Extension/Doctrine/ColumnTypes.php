<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Composer\InstalledVersions;
use Doctrine\DBAL\Types\Type as DbalType;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\ResourceType;

/**
 * What a column of a Doctrine type gives a property, and what it takes from one: phpstan-doctrine's
 * type descriptors, by the class that implements the Doctrine type, as a project may replace it.
 */
final class ColumnTypes
{
    /**
     * @return array{Type, Type}|null what the database gives, then what it takes; null for a Doctrine type phpstan-doctrine does not describe
     */
    public static function of(string $doctrineType): ?array
    {
        $class = DbalType::getTypesMap()[$doctrineType] ?? null;
        if (null === $class) {
            return null;
        }
        $array = Type::array(Types::arrayKey(), Type::mixed());
        $dbal4 = str_starts_with((string) InstalledVersions::getVersion('doctrine/dbal'), '4.');

        return match (ltrim($class, '\\')) {
            'Doctrine\DBAL\Types\AsciiStringType',
            'Doctrine\DBAL\Types\EnumType',
            'Doctrine\DBAL\Types\GuidType',
            'Doctrine\DBAL\Types\StringType',
            'Doctrine\DBAL\Types\TextType' => [Type::string(), Type::string()],
            'Doctrine\DBAL\Types\ArrayType',
            'Doctrine\DBAL\Types\JsonArrayType' => [$array, $array],
            'Doctrine\DBAL\Types\BigIntType' => [$dbal4 ? Type::int() : Types::numericString(), Type::union(Type::string(), Type::int())],
            'Doctrine\DBAL\Types\BinaryType' => [$dbal4 ? Type::string() : self::resource(), Type::mixed()],
            'Doctrine\DBAL\Types\BlobType' => [self::resource(), Type::mixed()],
            'Doctrine\DBAL\Types\BooleanType' => [Type::bool(), Type::bool()],
            'Doctrine\DBAL\Types\DateImmutableType',
            'Doctrine\DBAL\Types\DateTimeImmutableType',
            'Doctrine\DBAL\Types\DateTimeTzImmutableType',
            'Doctrine\DBAL\Types\TimeImmutableType' => [Type::namedObject('DateTimeImmutable'), Type::namedObject('DateTimeImmutable')],
            'Doctrine\DBAL\Types\DateTimeType',
            'Doctrine\DBAL\Types\DateTimeTzType',
            'Doctrine\DBAL\Types\DateType',
            'Doctrine\DBAL\Types\TimeType' => [Type::namedObject('DateTime'), Type::namedObject('DateTimeInterface')],
            'Doctrine\DBAL\Types\DateIntervalType' => [Type::namedObject('DateInterval'), Type::namedObject('DateInterval')],
            'Doctrine\DBAL\Types\DecimalType' => [Types::numericString(), Type::union(Type::string(), Type::float(), Type::int())],
            'Doctrine\DBAL\Types\FloatType',
            'Doctrine\DBAL\Types\SmallFloatType' => [Type::float(), Type::union(Type::float(), Type::int())],
            'Doctrine\DBAL\Types\IntegerType',
            'Doctrine\DBAL\Types\SmallIntType' => [Type::int(), Type::int()],
            // Whatever the property expects may come out of a JSON column.
            'Doctrine\DBAL\Types\JsonType' => [Type::never(), Type::union($array, Type::bool(), Type::float(), Type::int(), Type::null(), Type::namedObject('JsonSerializable'), Type::namedObject('stdClass'), Type::string())],
            'Doctrine\DBAL\Types\NumberType' => [Type::namedObject('BcMath\Number'), Type::namedObject('BcMath\Number')],
            'Doctrine\DBAL\Types\ObjectType' => [Type::object(), Type::object()],
            'Doctrine\DBAL\Types\SimpleArrayType' => [Type::list(Type::string()), Type::array(Types::arrayKey(), Type::string())],
            'Carbon\Doctrine\CarbonType' => [Type::namedObject('Carbon\Carbon'), Type::namedObject('DateTimeInterface')],
            'Carbon\Doctrine\CarbonImmutableType' => [Type::namedObject('Carbon\CarbonImmutable'), Type::namedObject('DateTimeInterface')],
            'Ramsey\Uuid\Doctrine\UuidType',
            'Ramsey\Uuid\Doctrine\UuidBinaryType',
            'Ramsey\Uuid\Doctrine\UuidBinaryOrderedTimeType' => self::orString('Ramsey\Uuid\UuidInterface'),
            'Symfony\Bridge\Doctrine\Types\UuidType' => self::orString('Symfony\Component\Uid\Uuid'),
            'Symfony\Bridge\Doctrine\Types\UlidType' => self::orString('Symfony\Component\Uid\Ulid'),
            default => null,
        };
    }

    /**
     * @return array{Type, Type}
     */
    private static function orString(string $class): array
    {
        return [Type::namedObject($class), Type::union(Type::string(), Type::namedObject($class))];
    }

    private static function resource(): Type
    {
        return Type::fromAtomic(new ResourceType(null));
    }
}
