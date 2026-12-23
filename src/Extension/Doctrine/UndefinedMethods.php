<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;

/**
 * The calls a repository's `__call()` rejects: no finder for a field of the entity.
 */
final readonly class UndefinedMethods implements MethodCallAnalysisHook
{
    public const string CODE = 'undefined-repository-method';

    public function __construct(
        private MagicFinders $finders,
    ) {
    }

    public function getTargets(): array
    {
        return [MethodTarget::allMethods('Doctrine\ORM\EntityRepository')];
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::ReceiverType, FileAnalysisRequirement::TargetSubtree];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $receiver = $context->receiverType;
        $classes = null === $receiver ? [] : Types::classes($receiver);
        // The call's own: the receiver may be a call too.
        $selectors = array_values(array_filter($context->source->getChildren($context->node), static fn (Node $child): bool => NodeKind::ClassLikeMemberSelector === $child->kind));
        if (null === $receiver || 1 !== \count($classes) || [] === $selectors) {
            return;
        }
        $selector = $selectors[0];
        $method = $context->source->getText($selector);
        if (1 !== preg_match('/^\w+$/', $method) || $context->codebase->methodExists($classes[0], $method) || null !== $this->finders->type($receiver, $method)) {
            return;
        }

        $context->report(Level::Error, self::CODE, Issue::new(\sprintf('Call to an undefined method %s::%s().', $classes[0], $method), $selector->span));
    }
}
