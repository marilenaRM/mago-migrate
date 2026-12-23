<?php

declare(strict_types=1);

namespace MagoMigrate\Psalm;

/**
 * Whether Psalm fails on an issue in a given file, as its Config::getReportingLevelForIssue() decides:
 * the issue's handler, or else the configuration's errorLevel; then the handler of its parent issue.
 */
final readonly class IssueLevels
{
    public function __construct(
        private Config $config,
    ) {
    }

    /**
     * An issue whose option is off is never looked for: no handler brings it back.
     */
    public function isLookedFor(string $issue): bool
    {
        $config = $this->config;

        if (IssueMapping::isMixed($issue)) {
            return $config->showsMixedIssues() || $this->isUnsuppressible($issue);
        }
        if (str_starts_with($issue, 'Tainted')) {
            return $config->option('runTaintAnalysis', true);
        }

        return match ($issue) {
            'PossiblyUnusedMethod', 'PossiblyUnusedParam', 'PossiblyUnusedProperty', 'PossiblyUnusedReturnValue',
            'UnusedClass', 'UnusedConstructor', 'UnusedDocblockParam', 'UnusedMethod', 'UnusedProperty', 'UnusedReturnValue' => $config->findsUnusedCode(),
            'UnevaluatedCode', 'UnnecessaryVarAnnotation', 'UnusedClosureParam', 'UnusedForeachValue', 'UnusedFunctionCall',
            'UnusedMethodCall', 'UnusedParam', 'UnusedVariable' => $config->findsUnusedVariables(),
            'ComplexFunction', 'ComplexMethod' => $config->option('limitMethodComplexity', false),
            'LiteralKeyUnshapedArray' => $config->option('disallowLiteralKeysOnUnshapedArrays', false),
            'MissingAbstractPureAnnotation', 'MissingImmutableAnnotation', 'MissingInterfaceImmutableAnnotation', 'MissingPureAnnotation' => $config->option('suggestPurityAnnotations', false),
            'MissingIterableValueType' => $config->option('reportMissingIterableValueType', false),
            'MissingOverrideAttribute' => $config->option('ensureOverrideAttribute', true),
            'MissingThrowsDocblock' => $config->option('checkForThrowsDocblock', false),
            'PossiblyUndefinedIntArrayOffset' => $config->option('ensureArrayIntOffsetsExist', false),
            'PossiblyUndefinedStringArrayOffset' => $config->option('ensureArrayStringOffsetsExist', false),
            'PossiblyUndefinedStringOffset' => $config->option('ensureStringOffsetsExist', false),
            'RedundantIdentityWithTrue' => !$config->option('allowBoolToLiteralBoolComparison', true),
            'UncaughtThrowInGlobalScope' => $config->option('checkForThrowsInGlobalScope', false),
            default => true,
        };
    }

    public function isError(string $issue, string $path): bool
    {
        if ($this->isUnsuppressible($issue)) {
            return true;
        }

        $handler = $this->config->handlers[$issue] ?? null;
        $isError = null === $handler ? IssueMapping::isErrorAt($issue, $this->config->errorLevel) : IssueHandler::ERROR === $handler->levelIn($path);

        $parent = IssueMapping::parent($issue);
        if ($isError && null !== $parent && isset($this->config->handlers[$parent])) {
            return IssueHandler::ERROR === $this->config->handlers[$parent]->levelIn($path);
        }

        return $isError;
    }

    /**
     * @return list<string> the paths where the issue's level may change
     */
    public function boundaries(string $issue): array
    {
        $boundaries = [];
        foreach ([$issue, IssueMapping::parent($issue)] as $name) {
            foreach ($this->config->handlers[$name ?? '']->pathLevels ?? [] as $pathLevel) {
                $boundaries = [...$boundaries, ...$pathLevel->paths];
            }
        }

        return array_values(array_unique($boundaries));
    }

    private function isUnsuppressible(string $issue): bool
    {
        return \in_array($issue, $this->config->unsuppressible, true);
    }
}
