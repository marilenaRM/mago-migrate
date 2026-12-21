<?php

declare(strict_types=1);

namespace MagoMigrate\Arkitect;

/**
 * A phparkitect.php as phpArkitect reads it.
 */
final readonly class Config
{
    /**
     * @param list<RuleSet> $sets one per `$config->add()`, in order
     */
    public function __construct(
        public string $file,
        public array $sets,
        public bool $parseCustomAnnotations = true,
    ) {
    }

    public function directory(): string
    {
        return \dirname($this->file);
    }

    /**
     * @return list<Rule> every rule, numbered from 1 in the order phpArkitect runs them
     */
    public function rules(): array
    {
        return array_merge(...array_map(static fn (RuleSet $set): array => $set->rules, $this->sets));
    }

    /**
     * @return list<string> every file a class set lists, by real path
     */
    public function files(): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (RuleSet $set): array => $set->files, $this->sets))));
    }
}
