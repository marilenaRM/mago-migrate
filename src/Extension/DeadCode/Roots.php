<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\Metadata\AttributeMetadata;
use Mago\Sdk\Analyzer\Type;

/**
 * The members used from outside the project's code, by a framework, a library or PHP.
 */
final class Roots
{
    /** @var array<string, true> member keys */
    private array $keys = [];

    public function __construct(
        public readonly Project $project,
    ) {
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->keys);
    }

    public function method(string $class, string $name): void
    {
        $this->add(MemberKind::Method, $class, strtolower($name));
    }

    public function property(string $class, string $name, bool $read = true, bool $write = true): void
    {
        if ($read) {
            $this->add(MemberKind::Read, $class, $name);
        }
        if ($write) {
            $this->add(MemberKind::Write, $class, $name);
        }
    }

    public function constant(string $class, string $name): void
    {
        $this->add(MemberKind::Constant, $class, $name);
        $this->add(MemberKind::EnumCase, $class, $name);
    }

    public function add(MemberKind $kind, string $class, string $name): void
    {
        foreach ($this->project->definers($kind, strtolower($class), $name) as $definer) {
            $this->keys[Member::keyOf($kind, $definer, $name)] = true;
        }
    }

    public function every(MemberKind $kind, string $class): void
    {
        foreach ($this->project->all($kind, strtolower($class)) as $name => $definer) {
            $this->keys[Member::keyOf($kind, $definer, $name)] = true;
        }
    }

    /** Every method of the class that a string of the type names: `'reset'`, `'reset()'` or in an array. */
    public function methodsNamedIn(string $class, ?Type $type): void
    {
        foreach (null === $type ? [] : Types::strings($type) as $string) {
            $this->method($class, trim($string, '()'));
        }
    }

    /**
     * @param list<AttributeMetadata> $attributes
     * @param list<string>            $names
     */
    public function has(array $attributes, array $names): bool
    {
        return [] !== $this->attributes($attributes, $names);
    }

    /**
     * @param list<AttributeMetadata> $attributes
     * @param list<string>            $names
     *
     * @return list<AttributeMetadata> those of a named class or of one below it
     */
    public function attributes(array $attributes, array $names): array
    {
        return array_values(array_filter($attributes, function (AttributeMetadata $attribute) use ($names): bool {
            foreach ($names as $name) {
                if ($this->project->is($attribute->name, $name)) {
                    return true;
                }
            }

            return false;
        }));
    }
}
