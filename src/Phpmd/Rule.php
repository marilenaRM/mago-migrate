<?php

declare(strict_types=1);

namespace MagoMigrate\Phpmd;

/**
 * A PHPMD rule as a ruleset enables it: its built-in name and the properties in effect,
 * PHPMD's defaults overridden by the ruleset's own values.
 */
final readonly class Rule
{
    /**
     * @param array<string, string> $properties
     */
    public function __construct(
        public string $name,
        public array $properties,
        public ?int $priority = null,
    ) {
    }

    public function property(string $name): string
    {
        return $this->properties[$name] ?? throw new \LogicException(\sprintf('PHPMD rule %s has no property "%s".', $this->name, $name));
    }

    public function intProperty(string $name): int
    {
        return (int) $this->property($name);
    }

    public function boolProperty(string $name): bool
    {
        return \in_array(strtolower($this->property($name)), ['true', '1', 'on', 'yes'], true);
    }
}
