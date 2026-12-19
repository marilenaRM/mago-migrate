<?php

declare(strict_types=1);

namespace MagoMigrate\Phpmd;

final readonly class Ruleset
{
    /**
     * @param list<Rule>   $rules
     * @param list<string> $unsupported     references outside PHPMD's built-in rules: custom rule classes, other ruleset files
     * @param list<string> $excludePatterns
     */
    public function __construct(
        public array $rules,
        public array $unsupported,
        public array $excludePatterns,
    ) {
    }

    public function has(string $rule): bool
    {
        return null !== $this->get($rule);
    }

    public function get(string $rule): ?Rule
    {
        foreach ($this->rules as $candidate) {
            if ($rule === $candidate->name) {
                return $candidate;
            }
        }

        return null;
    }
}
