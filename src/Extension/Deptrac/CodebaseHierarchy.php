<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Deptrac;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use MagoMigrate\Deptrac\Hierarchy;

/**
 * The inheritance of the classes Mago analyses, from one request's codebase. Deptrac follows the
 * edges of the classes it analyses only, so the walk stops at a vendor or built-in class.
 *
 * A request's codebase cannot answer once the request is over: make one per request.
 */
final class CodebaseHierarchy implements Hierarchy
{
    /** @var array<string, list<array{string, string}>> */
    private array $edges = [];

    /** @var array<string, ClassLikeMetadata|null> */
    private array $metadata = [];

    public function __construct(private readonly Codebase $codebase)
    {
    }

    public function metadata(string $class): ?ClassLikeMetadata
    {
        $key = strtolower(ltrim($class, '\\'));
        if (!\array_key_exists($key, $this->metadata)) {
            $this->metadata[$key] = $this->codebase->getClassLike($key);
        }

        return $this->metadata[$key];
    }

    public function inherits(string $class): array
    {
        $key = strtolower(ltrim($class, '\\'));
        if (isset($this->edges[$key])) {
            return $this->edges[$key];
        }

        $edges = [];
        $seen = [$key => true];
        $pending = $this->direct($key);
        while ([] !== $pending) {
            [$type, $name] = array_shift($pending);
            $edges[] = [$type, $name];
            if (!isset($seen[$name])) {
                $seen[$name] = true;
                $pending = [...$pending, ...$this->direct($name)];
            }
        }

        return $this->edges[$key] = $edges;
    }

    /**
     * @return list<array{string, string}>
     */
    private function direct(string $class): array
    {
        $metadata = $this->metadata($class);
        if (null === $metadata || !$metadata->flags->contains(MetadataFlags::USER_DEFINED)) {
            return [];
        }

        $edges = [];
        if (null !== $metadata->directParentClass) {
            $edges[] = [Hierarchy::EXTENDS, strtolower($metadata->directParentClass)];
        }
        // Deptrac records an interface's parents as implemented, and no interface of an enum.
        if (ClassLikeKind::Enum !== $metadata->kind) {
            foreach ($metadata->directParentInterfaces as $interface) {
                $edges[] = [Hierarchy::IMPLEMENTS, strtolower($interface)];
            }
        }
        foreach ($metadata->usedTraits as $trait) {
            $edges[] = [Hierarchy::USES, strtolower($trait)];
        }

        return $edges;
    }
}
