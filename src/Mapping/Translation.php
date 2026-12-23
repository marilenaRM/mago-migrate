<?php

declare(strict_types=1);

namespace MagoMigrate\Mapping;

/**
 * What one source rule becomes in Mago.
 */
final readonly class Translation
{
    /** The code a translation reports under when `mago guard` takes it over: guard issues are named after the kind of use, not the rule. */
    public const string GUARD = 'guard';

    /**
     * @param array<string, array<string, bool|int|float|string|list<string>>> $lintRules the `mago lint` rules that take over, with their mago.toml options
     * @param list<string>                                   $analyzerCodes    the `mago analyze` issue codes that take over
     * @param array<string, bool|list<string>>               $analyzerSettings [analyzer] settings those codes need
     * @param list<string>                                   $notes
     * @param list<string>                                   $extensionCodes   the issue codes of Mago extension rules that take over
     * @param array<string, bool|int|string>                 $formatterSettings [formatter] settings of `mago fmt` that take over
     * @param list<array<string, string|list<string>>>        $guardRestrictions `[[guard.perimeter.restrictions]]` entries that take over
     * @param list<array{namespace: string, permit: list<string|array{path: string, kinds: list<string>}>, reason: string}> $guardRules `[[guard.perimeter.rules]]` entries that take over: allowlists, one per depending namespace
     */
    public function __construct(
        public string $sourceRule,
        public Status $status,
        public array $lintRules = [],
        public array $analyzerCodes = [],
        public array $analyzerSettings = [],
        public array $notes = [],
        public array $extensionCodes = [],
        public array $formatterSettings = [],
        public array $guardRestrictions = [],
        public array $guardRules = [],
    ) {
    }

    public static function missing(string $sourceRule, string ...$notes): self
    {
        return new self($sourceRule, Status::Missing, notes: array_values($notes));
    }

    /**
     * @param list<string> $notes
     * @param list<string> $extensionCodes added to the translation's own
     */
    public function with(array $notes, array $extensionCodes = []): self
    {
        return new self($this->sourceRule, $this->status, $this->lintRules, $this->analyzerCodes, $this->analyzerSettings, $notes, array_values(array_unique([...$this->extensionCodes, ...$extensionCodes])), $this->formatterSettings, $this->guardRestrictions, $this->guardRules);
    }

    /**
     * @return list<string> the Mago codes reporting this rule's findings
     */
    public function magoCodes(): array
    {
        return [...array_keys($this->lintRules), ...$this->extensionCodes, ...$this->analyzerCodes, ...([] === $this->guardRestrictions && [] === $this->guardRules ? [] : [self::GUARD])];
    }
}
