<?php

declare(strict_types=1);

namespace MagoMigrate\TwigCsFixer;

/**
 * What Twig-CS-Fixer makes of a configuration.
 */
final readonly class Config
{
    /**
     * @param list<Rule>   $rules
     * @param list<string> $directories where the finder looks, absolute
     * @param list<string> $files       the files it finds, absolute
     * @param string|null  $twigVersion the version of Twig that Twig-CS-Fixer runs with
     * @param list<string> $entered     the directories in those that the finder goes into, absolute, even when it keeps none of their files
     */
    public function __construct(
        public array $rules,
        public array $directories = [],
        public array $files = [],
        public ?string $twigVersion = null,
        public array $entered = [],
    ) {
    }

    /**
     * @return list<Rule> the project's own rules with the short name of a built-in one, the only name Twig-CS-Fixer reports
     */
    public function homonyms(): array
    {
        $builtIn = [];
        foreach ($this->rules as $rule) {
            if ($rule->isBuiltIn()) {
                $builtIn[$rule->name()] = true;
            }
        }

        return array_values(array_filter($this->rules, static fn (Rule $rule): bool => !$rule->isBuiltIn() && isset($builtIn[Rule::shortName($rule->class)])));
    }
}
