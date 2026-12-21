<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Analyzer;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;

/**
 * The class hierarchy as PDepend sees it. PDepend only knows the classes it parsed: here, those of
 * Mago's analysed paths, which Mago marks user-defined, and not those of its `includes` (`vendor`)
 * or built in. Such a parent ends a class's parent chain, and such an interface is read as a class,
 * so implementing it does not make a subtype.
 *
 * A worker handles several of Mago's requests at once, each in its own fiber, and a codebase request
 * suspends the fiber that makes it. So a Hierarchy belongs to one request and asks Mago through that
 * request's codebase: asked through another request's codebase, which may be over, Mago never
 * answered and the run failed after 30 s. What Mago answered is kept in a cache all requests share.
 */
final class Hierarchy
{
    /** @var array<string, true> the classes whose hierarchy this request is building */
    private array $visiting = [];

    public function __construct(
        private readonly Codebase $codebase,
        private readonly HierarchyCache $cache = new HierarchyCache(),
    ) {
    }

    public function codebase(): Codebase
    {
        return $this->codebase;
    }

    /**
     * Fetches, in one request, the metadata of the classes not fetched yet: a request costs a round trip.
     *
     * @param list<string> $classes lowercase names
     */
    public function know(array $classes): void
    {
        $unknown = array_values(array_unique(array_filter($classes, fn (string $class): bool => !\array_key_exists($class, $this->cache->metadata))));
        if ([] === $unknown) {
            return;
        }

        foreach ($this->codebase->getMultipleClassLikes($unknown) as $index => $metadata) {
            $this->cache->metadata[$unknown[$index]] = true === $metadata?->flags->contains(MetadataFlags::USER_DEFINED) ? $metadata : null;
        }
    }

    /** The metadata of a class PDepend would have parsed, null for any other. */
    public function project(string $class): ?ClassLikeMetadata
    {
        $this->know([$class]);

        return $this->cache->metadata[$class];
    }

    /**
     * PDepend's builder resolves an unqualified docblock name to the first class it parsed with that
     * short name, in any namespace. Its parse order is not known here: of several, the first by name.
     *
     * @return string|null the class's lowercase name, null when the project has none of that name
     */
    public function firstNamed(string $shortName): ?string
    {
        if (null === $this->cache->shortNames) {
            $shortNames = [];
            foreach ($this->codebase->getClassLikeNames() as $name) {
                $short = strtolower(false === ($slash = strrpos($name, '\\')) ? $name : substr($name, $slash + 1));
                $shortNames[$short][] = strtolower($name);
            }
            foreach ($shortNames as &$names) {
                sort($names);
            }
            unset($names);
            $this->cache->shortNames = $shortNames;
        }

        $candidates = $this->cache->shortNames[strtolower($shortName)] ?? [];
        $this->know($candidates);
        foreach ($candidates as $name) {
            if (null !== $this->cache->metadata[$name]) {
                return $name;
            }
        }

        return null;
    }

    /**
     * PDepend's `getParentClasses()`: the parent chain, up to the first class it did not parse.
     *
     * @return list<string> lowercase names, nearest first
     */
    public function parents(string $class): array
    {
        return $this->hierarchyOf($class)['parents'];
    }

    /**
     * PDepend's `isSubtypeOf()` both ways: a class is a subtype of every class up its parent chain,
     * and of every interface PDepend parsed that it or those parents implement.
     */
    public function related(string $class, string $other): bool
    {
        $hierarchy = $this->hierarchyOf($class);

        return \in_array($other, $hierarchy['parents'], true)
            || \in_array($other, $hierarchy['interfaces'], true)
            || \in_array($class, $this->hierarchyOf($other)['parents'], true);
    }

    /**
     * The classes of the project that extend the class directly.
     *
     * @return list<string> lowercase names
     */
    public function children(string $class): array
    {
        $this->knowChildren([$class]);

        return $this->cache->children[$class];
    }

    /**
     * Fetches, in one request, the child classes of the classes not fetched yet.
     *
     * @param list<string> $classes lowercase names
     */
    public function knowChildren(array $classes): void
    {
        $unknown = array_values(array_unique(array_filter($classes, fn (string $class): bool => !isset($this->cache->children[$class]))));
        if ([] === $unknown) {
            return;
        }

        $descendants = $this->codebase->getMultipleDirectClassDescendants($unknown);
        $this->know(array_map(strtolower(...), array_merge(...$descendants)));
        foreach ($unknown as $index => $class) {
            $this->cache->children[$class] = array_values(array_filter(
                array_map(strtolower(...), $descendants[$index] ?? []),
                // Mago names an anonymous class `{anonymous-class:…}`; PDepend does not count it as a child.
                fn (string $child): bool => !str_starts_with($child, '{') && ClassLikeKind::Class_ === $this->cache->metadata[$child]?->kind,
            ));
        }
    }

    /**
     * Only a finished hierarchy goes to the shared cache: a request suspends while Mago answers, and
     * another request must not read a half-built one.
     *
     * @return array{parents: list<string>, interfaces: list<string>}
     */
    private function hierarchyOf(string $class): array
    {
        if (isset($this->cache->hierarchy[$class])) {
            return $this->cache->hierarchy[$class];
        }

        $metadata = $this->project($class);
        // A class outside the project has no hierarchy PDepend knows; a cycle ends here.
        if (null === $metadata || isset($this->visiting[$class])) {
            return ['parents' => [], 'interfaces' => []];
        }

        $this->visiting[$class] = true;
        try {
            $interfaces = array_map(strtolower(...), $metadata->directParentInterfaces);
            $parent = null === $metadata->directParentClass || ClassLikeKind::Interface === $metadata->kind ? null : strtolower($metadata->directParentClass);
            $this->know([...$interfaces, ...(null === $parent ? [] : [$parent])]);

            $known = [];
            foreach ($interfaces as $interface) {
                if (ClassLikeKind::Interface === $this->cache->metadata[$interface]?->kind) {
                    $known = [...$known, $interface, ...$this->hierarchyOf($interface)['interfaces']];
                }
            }

            $parents = [];
            if (null !== $parent) {
                $above = $this->hierarchyOf($parent);
                $parents = [$parent, ...$above['parents']];
                $known = [...$known, ...$above['interfaces']];
            }
        } finally {
            unset($this->visiting[$class]);
        }

        return $this->cache->hierarchy[$class] = ['parents' => $parents, 'interfaces' => array_values(array_unique($known))];
    }
}
