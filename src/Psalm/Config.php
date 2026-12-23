<?php

declare(strict_types=1);

namespace MagoMigrate\Psalm;

/**
 * What a psalm.xml says that Mago has settings for, and what is left.
 */
final readonly class Config
{
    /** Psalm's level when the configuration gives none. */
    public const int DEFAULT_LEVEL = 2;

    /**
     * @param string                      $directory           absolute: the paths of the configuration start from it
     * @param int                         $errorLevel          1, the strictest, to 8
     * @param array<string, bool>         $options             the boolean attributes the configuration sets
     * @param array<string, IssueHandler> $handlers            by issue
     * @param list<string>                $projectPaths        absolute
     * @param list<string>                $ignoredPaths        absolute; Psalm reads them for their types
     * @param list<string>                $extraPaths          absolute; read for their types
     * @param list<string>                $ignoredExceptions   the class alone
     * @param list<string>                $ignoredHierarchies  the class and its descendants
     * @param list<string>                $forbiddenFunctions
     * @param list<string>                $unsuppressible      issues no handler and no level silences
     * @param list<string>                $plugins             class or file names
     * @param list<string>                $otherElements       the elements with content that nothing above holds, such as stubs
     */
    public function __construct(
        public string $directory,
        public int $errorLevel = self::DEFAULT_LEVEL,
        public array $options = [],
        public array $handlers = [],
        public array $projectPaths = [],
        public array $ignoredPaths = [],
        public array $extraPaths = [],
        public ?string $phpVersion = null,
        public array $ignoredExceptions = [],
        public array $ignoredHierarchies = [],
        public array $forbiddenFunctions = [],
        public array $unsuppressible = [],
        public array $plugins = [],
        public array $otherElements = [],
        public ?string $baseline = null,
    ) {
    }

    public function option(string $name, bool $default): bool
    {
        return $this->options[$name] ?? $default;
    }

    public function findsUnusedCode(): bool
    {
        return $this->option('findUnusedCode', true);
    }

    /**
     * Looking for unused code looks for unused variables too, whatever findUnusedVariablesAndParams says.
     */
    public function findsUnusedVariables(): bool
    {
        return $this->findsUnusedCode() || $this->option('findUnusedVariablesAndParams', false);
    }

    /**
     * Without this, no handler brings the Mixed* issues back.
     */
    public function showsMixedIssues(): bool
    {
        return $this->option('reportMixedIssues', $this->errorLevel < 3);
    }
}
