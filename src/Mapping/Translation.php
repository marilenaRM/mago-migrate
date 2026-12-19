<?php

declare(strict_types=1);

namespace MagoMigrate\Mapping;

/**
 * What one source rule becomes in Mago.
 */
final readonly class Translation
{
    /**
     * @param array<string, array<string, bool|int|float|string|list<string>>> $lintRules the `mago lint` rules that take over, with their mago.toml options
     * @param list<string>                                   $analyzerCodes    the `mago analyze` issue codes that take over
     * @param array<string, bool>                            $analyzerSettings [analyzer] settings those codes need
     * @param list<string>                                   $notes
     */
    public function __construct(
        public string $sourceRule,
        public Status $status,
        public array $lintRules = [],
        public array $analyzerCodes = [],
        public array $analyzerSettings = [],
        public array $notes = [],
    ) {
    }

    public static function missing(string $sourceRule, string ...$notes): self
    {
        return new self($sourceRule, Status::Missing, notes: array_values($notes));
    }

    /**
     * @return list<string> the Mago codes reporting this rule's findings
     */
    public function magoCodes(): array
    {
        return [...array_keys($this->lintRules), ...$this->analyzerCodes];
    }
}
