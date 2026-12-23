<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;

/**
 * `getRepository()` returns the entity's own repository class: Doctrine's documentation only tells
 * an EntityRepository of the entity.
 */
final readonly class RepositoryTypes implements MethodReturnTypeProvider
{
    public function __construct(
        private Metadata $metadata,
        private string $defaultRepository,
    ) {
    }

    public function getTargets(): array
    {
        return [
            MethodTarget::exact('Doctrine\Persistence\ObjectManager', 'getRepository'),
            MethodTarget::exact('Doctrine\Persistence\ManagerRegistry', 'getRepository'),
        ];
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $argument = $context->invocation->getArgument(0, 'className', 'persistentObject')?->type;
        $entities = null === $argument ? null : Types::namedClasses($argument);
        if (null === $entities || [] === $entities) {
            return null;
        }

        $types = [];
        foreach ($entities as $entity) {
            $metadata = $this->metadata->of($entity);
            // Another object manager's class, an ODM document for instance.
            if (null === $metadata) {
                return null;
            }
            $repository = $metadata->customRepositoryClassName ?? $this->defaultRepository;
            $templates = $context->codebase->getClass($repository)->templates ?? [];
            $types[] = [] === $templates ? Type::namedObject($repository) : Type::namedObject($repository, Type::namedObject($entity));
        }

        return 1 === \count($types) ? $types[0] : Type::union(...$types);
    }
}
