<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

/**
 * Turns a Deptrac layer into Mago guard selectors.
 *
 * A collector whose pattern is a plain namespace prefix (`^App\\Domain\\.*`), and a composer
 * collector, become globs that also hold for code written later. Any other collector is
 * resolved against the classes found today, and its classes grouped into the fewest
 * namespaces that hold nothing else.
 */
final class SelectorBuilder
{
    /** @var array<string, Selection> */
    private array $layers = [];

    /** @var array<string, array{direct?: list<string>, children?: array<string, true>}> namespace => its own classes and child namespaces */
    private array $tree = [];

    /**
     * @param list<Symbol> $universe the classes Deptrac analyses
     */
    public function __construct(
        private readonly LayerResolver $resolver,
        private readonly Config $config,
        private readonly array $universe,
    ) {
        foreach ($universe as $symbol) {
            $namespace = $symbol->namespace();
            $this->tree[$namespace]['direct'][] = $symbol->name;
            while ('' !== $namespace) {
                $parent = false === strrpos($namespace, '\\') ? '' : substr($namespace, 0, (int) strrpos($namespace, '\\'));
                $this->tree[$parent]['children'][$namespace] = true;
                $namespace = $parent;
            }
        }
    }

    /**
     * A layer whose collectors LayerResolver supports, private ones read as public.
     */
    public function layer(string $layer): Selection
    {
        if (isset($this->layers[$layer])) {
            return $this->layers[$layer];
        }

        $selection = new Selection();
        $resolvedNow = false;
        foreach ($this->config->layers[$layer] ?? [] as $collector) {
            if (true === ($collector['private'] ?? false)) {
                $selection = $selection->with(new Selection(notes: ['A private collector is read as a public one: Mago lets the layers allowed to use this one use its private classes too.']));
            }
            $static = $this->staticSelection($collector);
            if (null === $static) {
                $resolvedNow = true;

                continue;
            }
            $selection = $selection->with($static);
        }

        if ($resolvedNow) {
            $members = array_values(array_filter($this->universe, fn (Symbol $symbol): bool => isset($this->resolver->layersOf($symbol)[$layer])));
            $selection = $selection->with($this->symbols($members))->with(new Selection(notes: ['Resolved against the classes found today: run the migration again when new namespaces join the layer.']));
        }

        return $this->layers[$layer] = $selection;
    }

    /**
     * The fewest selectors taking exactly these classes, out of all the analysed ones.
     *
     * @param list<Symbol> $members
     */
    public function symbols(array $members): Selection
    {
        $names = array_fill_keys(array_map(static fn (Symbol $symbol): string => $symbol->name, $members), true);
        if ([] === $names) {
            return new Selection();
        }

        return $this->compress('', $names);
    }

    /**
     * @param array<array-key, mixed> $collector
     */
    private function staticSelection(array $collector): ?Selection
    {
        $value = $collector['value'] ?? null;

        return match ($collector['type'] ?? null) {
            'classLike', 'className' => \is_string($value) ? $this->prefixSelection($value) : null,
            'classNameRegex' => \is_string($value) && 1 === preg_match('/^([#\/~])(.*)\1i?$/s', $value, $matches) ? $this->prefixSelection($matches[2]) : null,
            'composer' => $this->composerSelection($collector),
            'layer' => \is_string($value) && $this->isStatic($value, []) ? $this->layer($value) : null,
            default => null,
        };
    }

    /**
     * @param list<string> $visited
     */
    private function isStatic(string $layer, array $visited): bool
    {
        if (\in_array($layer, $visited, true)) {
            return false;
        }
        foreach ($this->config->layers[$layer] ?? [] as $collector) {
            $nested = \is_string($collector['value'] ?? null) ? $collector['value'] : '';
            $static = 'layer' === ($collector['type'] ?? null) ? $this->isStatic($nested, [...$visited, $layer]) : null !== $this->staticSelection($collector);
            if (!$static) {
                return false;
            }
        }

        return true;
    }

    /**
     * A pattern that is a namespace and nothing more: an optional `^`, escaped backslashes
     * and name characters ending with a backslash, then `.*`, `.+` or nothing.
     */
    private function prefixSelection(string $pattern): ?Selection
    {
        if (1 !== preg_match('/^(\^?)((?:[A-Za-z0-9_]+\\\\\\\\)+)(\.\*|\.\+)?$/', $pattern, $matches)) {
            return null;
        }

        $namespace = rtrim(str_replace('\\\\', '\\', $matches[2]), '\\');
        $notes = '' === $matches[1] ? ['A pattern without `^` also matches the namespace further into a name; it is read as a prefix.'] : [];

        return new Selection([$namespace.'\\**'], [$namespace.'\\'], $notes);
    }

    /**
     * @param array<array-key, mixed> $collector
     */
    private function composerSelection(array $collector): ?Selection
    {
        $selection = new Selection();
        foreach ($this->resolver->composerNamespaces($collector) as $namespace) {
            // A PSR-0 prefix such as `Twig_` is not a namespace.
            if (!str_ends_with($namespace, '\\')) {
                return null;
            }
            $namespace = rtrim($namespace, '\\');
            $selection = $selection->with(new Selection([$namespace.'\\**'], [$namespace.'\\']));
        }

        return $selection;
    }

    /**
     * @param array<string, true> $members
     */
    private function compress(string $namespace, array $members): Selection
    {
        $direct = $this->tree[$namespace]['direct'] ?? [];
        $children = array_keys($this->tree[$namespace]['children'] ?? []);
        if ('' !== $namespace && $this->allIn($namespace, $members)) {
            return new Selection([$namespace.'\\**'], [$namespace.'\\']);
        }

        $selection = new Selection();
        $inLayer = array_values(array_filter($direct, static fn (string $name): bool => isset($members[$name])));
        if ([] !== $inLayer) {
            if ('' === $namespace) {
                $selection = new Selection($inLayer, notes: ['Classes of the global namespace are not checked as dependers.'], unselectable: $inLayer);
            } elseif (\count($inLayer) === \count($direct)) {
                $selection = new Selection([$namespace.'\\*'], [$namespace.'*'], $this->siblingNotes($namespace));
            } else {
                $selection = new Selection($inLayer, notes: [\sprintf('Mago tells dependers apart by namespace only: the %d of %d classes of %s in the layer are not checked as dependers.', \count($inLayer), \count($direct), $namespace)], unselectable: $inLayer);
            }
        }

        foreach ($children as $child) {
            if ($this->anyIn($child, $members)) {
                $selection = $selection->with($this->compress($child, $members));
            }
        }

        return $selection;
    }

    /**
     * `App\Domain*` selects the namespace App\Domain alone, but also any sibling whose name starts the same.
     *
     * @return list<string>
     */
    private function siblingNotes(string $namespace): array
    {
        $separator = strrpos($namespace, '\\');
        $parent = false === $separator ? '' : substr($namespace, 0, $separator);
        foreach (array_keys($this->tree[$parent]['children'] ?? []) as $sibling) {
            if ($sibling !== $namespace && str_starts_with($sibling, $namespace)) {
                return [\sprintf('`%s*` also takes the dependers of %s.', $namespace, $sibling)];
            }
        }

        return [];
    }

    /**
     * @param array<string, true> $members
     */
    private function allIn(string $namespace, array $members): bool
    {
        foreach ($this->tree[$namespace]['direct'] ?? [] as $name) {
            if (!isset($members[$name])) {
                return false;
            }
        }
        foreach (array_keys($this->tree[$namespace]['children'] ?? []) as $child) {
            if (!$this->allIn($child, $members)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, true> $members
     */
    private function anyIn(string $namespace, array $members): bool
    {
        foreach ($this->tree[$namespace]['direct'] ?? [] as $name) {
            if (isset($members[$name])) {
                return true;
            }
        }
        foreach (array_keys($this->tree[$namespace]['children'] ?? []) as $child) {
            if ($this->anyIn($child, $members)) {
                return true;
            }
        }

        return false;
    }
}
