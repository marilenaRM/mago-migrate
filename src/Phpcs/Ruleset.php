<?php

declare(strict_types=1);

namespace MagoMigrate\Phpcs;

/**
 * The sniffs a PHP_CodeSniffer ruleset runs, once the standards it includes are expanded.
 */
final readonly class Ruleset
{
    /**
     * @param list<Sniff>  $sniffs
     * @param list<string> $excludePatterns as PHP_CodeSniffer writes them
     * @param list<string> $paths           the ruleset's `<file>` elements, absolute
     * @param bool         $warnings        whether the ruleset shows warnings (`<arg value="n"/>` hides them)
     */
    public function __construct(
        public string $source,
        public array $sniffs,
        public array $excludePatterns = [],
        public array $paths = [],
        public bool $warnings = true,
    ) {
    }

    public function get(string $code): ?Sniff
    {
        foreach ($this->sniffs as $sniff) {
            if ($code === $sniff->code) {
                return $sniff;
            }
        }

        return null;
    }

    public function has(string $code): bool
    {
        return null !== $this->get($code);
    }
}
