<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Mago\Sdk\Analyzer\MethodReturnTypeProvider;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\ReturnTypeProviderContext;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\UndeclaredReturnTypeProvider;

/**
 * The `findBy<Field>()`, `findOneBy<Field>()` and `countBy<Field>()` a repository answers through
 * `__call()`.
 */
final readonly class MagicFinders implements MethodReturnTypeProvider, UndeclaredReturnTypeProvider
{
    public function __construct(
        private Metadata $metadata,
        private Repositories $repositories,
    ) {
    }

    public function getTargets(): array
    {
        return array_map(static fn (string $method): MethodTarget => MethodTarget::exact('Doctrine\ORM\EntityRepository', $method), ['findBy*', 'findOneBy*', 'countBy*']);
    }

    public function getReturnType(ReturnTypeProviderContext $context): ?Type
    {
        $receiver = $context->invocation->receiverType;

        return null === $receiver ? null : $this->type($receiver, $context->invocation->name);
    }

    /** The type a finder returns; null when the method is none, or its field does not exist. */
    public function type(Type $repository, string $method): ?Type
    {
        if (1 !== preg_match('/^(findBy|findOneBy|countBy)(.+)$/i', $method, $parts) || null === $entity = $this->repositories->entity($repository)) {
            return null;
        }
        $field = lcfirst(str_replace([' ', '_', '-'], '', ucwords($parts[2], ' _-')));
        $metadata = $this->metadata->of($entity);
        if (null === $metadata || (!$metadata->hasField($field) && !$metadata->hasAssociation($field))) {
            return null;
        }

        return match (strtolower($parts[1])) {
            'findby' => Type::list(Type::namedObject($entity)),
            'findoneby' => Types::nullable(Type::namedObject($entity)),
            default => Type::int(),
        };
    }
}
