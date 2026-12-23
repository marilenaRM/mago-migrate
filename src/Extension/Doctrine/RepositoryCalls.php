<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;

/**
 * phpstan-doctrine's RepositoryMethodCallRule: the fields `findBy()`, `findOneBy()` and `count()` are given.
 */
final readonly class RepositoryCalls implements MethodCallAnalysisHook
{
    public const string CODE = 'unknown-field';

    public function __construct(
        private Metadata $metadata,
        private Repositories $repositories,
        private bool $checkOrderByFields,
    ) {
    }

    public function getTargets(): array
    {
        return array_map(static fn (string $method): MethodTarget => MethodTarget::exact('Doctrine\Persistence\ObjectRepository', $method), ['findBy', 'findOneBy', 'count']);
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::ReceiverType, FileAnalysisRequirement::ArgumentTypes, FileAnalysisRequirement::TargetSubtree];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $entity = null === $context->receiverType ? null : $this->repositories->entity($context->receiverType);
        $metadata = null === $entity ? null : $this->metadata->of($entity);
        if (null === $metadata) {
            return;
        }

        // The criteria, then the order; count() takes the criteria alone.
        foreach (\array_slice($context->argumentTypes, 0, $this->checkOrderByFields ? 2 : 1) as $argument) {
            foreach (null === $argument ? [] : Types::stringKeys($argument) as $field) {
                if (!$metadata->hasField($field) && !$metadata->hasAssociation($field)) {
                    $context->report(Level::Error, self::CODE, Issue::new(\sprintf('Entity %s does not have a field named $%s.', $entity, $field), $context->node->span));
                }
            }
        }
    }
}
