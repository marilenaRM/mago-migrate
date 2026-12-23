<?php

declare(strict_types=1);

namespace MagoMigrate\TwigCsFixer;

/**
 * A rule of a Twig-CS-Fixer ruleset, with its options.
 */
final readonly class Rule
{
    private const string NAMESPACE = 'TwigCsFixer\\Rules\\';

    /**
     * @param array<string, mixed> $options as the rule's `getConfiguration()` names them
     * @param bool                 $runs    false for a rule that fixes nothing, when the configuration does not allow those
     */
    public function __construct(
        public string $class,
        public array $options = [],
        public bool $runs = true,
    ) {
    }

    public function isBuiltIn(): bool
    {
        return str_starts_with($this->class, self::NAMESPACE);
    }

    /**
     * The name Twig-CS-Fixer's documentation gives it, such as `VariableNameRule`; the class of a custom rule.
     */
    public function name(): string
    {
        return $this->isBuiltIn() ? self::shortName($this->class) : $this->class;
    }

    public static function shortName(string $class): string
    {
        return substr((string) strrchr('\\'.$class, '\\'), 1);
    }
}
