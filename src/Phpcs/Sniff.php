<?php

declare(strict_types=1);

namespace MagoMigrate\Phpcs;

/**
 * A sniff a ruleset runs, with what the ruleset sets for it.
 */
final readonly class Sniff
{
    /**
     * @param string               $code            such as `PSR12.Files.FileHeader`
     * @param array<string, mixed> $properties      resolved: the ruleset's over the sniff's own
     * @param array<string, mixed> $defaults        the sniff's own
     * @param list<string>         $silenced        messages the ruleset turns off, such as `TooLong`
     * @param list<string>|null    $only            the only messages the ruleset runs; null for all but the silenced
     * @param list<string>         $excludePatterns files the ruleset keeps this sniff from, as PHP_CodeSniffer writes them
     * @param list<string>         $includePatterns the only files the ruleset runs this sniff on
     */
    public function __construct(
        public string $code,
        public array $properties = [],
        public array $defaults = [],
        public array $silenced = [],
        public ?array $only = null,
        public array $excludePatterns = [],
        public array $includePatterns = [],
    ) {
    }

    public function standard(): string
    {
        return explode('.', $this->code)[0];
    }

    /**
     * A ruleset's XML gives strings: `"120"`, or `"true"` in a list.
     */
    public function int(string $property, int $default = 0): int
    {
        $value = $this->properties[$property] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }

    public function bool(string $property): bool
    {
        return \in_array($this->properties[$property] ?? false, [true, 'true', '1', 1], true);
    }

    public function runs(string $message): bool
    {
        return null === $this->only ? !\in_array($message, $this->silenced, true) : \in_array($message, $this->only, true);
    }
}
