<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Doctrine\ORM\Query\QueryException;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;

/**
 * phpstan-doctrine's DqlRule: Doctrine parses the DQL given to `createQuery()`.
 */
final readonly class DqlCalls implements MethodCallAnalysisHook
{
    public const string CODE = 'invalid-dql';

    public function __construct(
        private Metadata $metadata,
    ) {
    }

    public function getTargets(): array
    {
        return [MethodTarget::exact('Doctrine\ORM\EntityManagerInterface', 'createQuery')];
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::ArgumentTypes, FileAnalysisRequirement::TargetSubtree];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $argument = $context->argumentTypes[0] ?? null;
        foreach (null === $argument ? [] : Types::literalStrings($argument) as $dql) {
            try {
                $this->metadata->managerForDql($dql)?->createQuery($dql)->getAST();
            } catch (QueryException $exception) {
                $context->report(Level::Error, self::CODE, Issue::new('DQL: '.$exception->getMessage(), $context->node->span));
            } catch (\AssertionError) {
                // Doctrine's parser asserts what it does not report.
            }
        }
    }
}
