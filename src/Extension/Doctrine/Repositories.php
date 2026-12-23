<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use phpDocumentor\Reflection\FqsenResolver;
use phpDocumentor\Reflection\Types\ContextFactory;

/**
 * The entity of a repository: the argument of its type, or what its class's `@extends` gives to
 * Doctrine's repository, which Mago's metadata does not hold.
 */
final class Repositories
{
    private const array DOCTRINE = ['Doctrine\Persistence\ObjectRepository', 'Doctrine\ORM\EntityRepository'];

    /** @var array<string, string|false> by class: the entity it is bound to, or false when its own type argument tells */
    private array $entities = [];

    public function entity(Type $repository): ?string
    {
        // PHPStan checks nothing on a union of repositories either.
        $entities = [];
        foreach ($repository->atomicTypes as $atomic) {
            if ($atomic instanceof NamedObjectType && null !== $entity = $this->entityOf($atomic)) {
                $entities[$entity] = true;
            }
        }

        return 1 === \count($entities) ? array_key_first($entities) : null;
    }

    private function entityOf(NamedObjectType $repository): ?string
    {
        $entity = $this->entities[$repository->name] ??= $this->boundEntity($repository->name);
        if (false !== $entity) {
            return '' === $entity ? null : $entity;
        }

        $classes = isset($repository->parameters[0]) ? Types::classes($repository->parameters[0]) : [];

        return 1 === \count($classes) ? $classes[0] : null;
    }

    /**
     * @return string|false an empty string when the class does not tell
     */
    private function boundEntity(string $class): string|false
    {
        try {
            if (!class_exists($class) && !interface_exists($class)) {
                return '';
            }
            $reflection = new \ReflectionClass($class);
        } catch (\Throwable) {
            return '';
        }

        // Each generation passes an entity on, or its own template.
        $generic = true;
        while (!\in_array($reflection->getName(), self::DOCTRINE, true)) {
            $documentation = (string) $reflection->getDocComment();
            if (1 === preg_match('/@(?:template-|phpstan-|psalm-)?(?:extends|implements)\s+[\w\\\\]*Repository\w*\s*<\s*([\w\\\\]+)\s*>/', $documentation, $argument)) {
                $generic = 1 === preg_match('/@(?:phpstan-|psalm-)?template(?:-covariant)?\s+'.preg_quote($argument[1], '/').'\b/', $documentation);
                if (!$generic) {
                    return ltrim((string) (new FqsenResolver())->resolve($argument[1], (new ContextFactory())->createFromReflector($reflection)), '\\');
                }
            } else {
                $generic = false;
            }

            $parent = $reflection->getParentClass();
            if (false === $parent) {
                break;
            }
            $reflection = $parent;
        }

        return $generic ? false : '';
    }
}
