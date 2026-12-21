<?php

declare(strict_types=1);

namespace MagoMigrate\CsFixer;

/**
 * The fixers a PHP-CS-Fixer configuration runs, each with its options resolved against the
 * fixer's defaults.
 */
final readonly class Rules
{
    /**
     * @param array<string, array<string, mixed>> $fixers      fixer name => resolved options, in the configuration's order
     * @param list<string>                        $unsupported rules the migration cannot read: custom fixers, unknown names
     */
    public function __construct(
        public string $source,
        public array $fixers,
        public bool $riskyAllowed = false,
        public string $indent = '    ',
        public string $lineEnding = "\n",
        public array $unsupported = [],
    ) {
    }

    public function has(string $fixer): bool
    {
        return isset($this->fixers[$fixer]);
    }
}
