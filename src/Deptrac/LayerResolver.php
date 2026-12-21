<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

/**
 * Sorts symbols into layers the way Deptrac's collectors do: those that only look at a
 * class-like's name, kind and file, and with a hierarchy those that read its inheritance.
 */
final class LayerResolver
{
    /** Collector types this resolver evaluates; Deptrac's other collectors need the code's AST. */
    public const array SUPPORTED = ['classLike', 'className', 'classNameRegex', 'class', 'interface', 'trait', 'directory', 'composer', 'layer', 'bool'];

    /** Collector types a hierarchy lets this resolver evaluate too. */
    public const array HIERARCHY = ['extends', 'implements', 'inherits', 'uses'];

    /** @var array<string, list<string>> composer collector namespaces, by lock file and packages, for every resolver */
    private static array $composerNamespaces = [];

    /** @var array<string, array<string, bool>> layers by symbol name, true for a public membership */
    private array $resolved = [];

    public function __construct(
        private readonly Config $config,
        private readonly ?Hierarchy $hierarchy = null,
    ) {
    }

    /**
     * @param list<string> $visited
     *
     * @return list<string> the collector types of $layer, those of the layers it references included, this resolver cannot evaluate
     */
    public function unsupportedCollectors(string $layer, array $visited = []): array
    {
        if (\in_array($layer, $visited, true)) {
            return [];
        }

        $unsupported = [];
        foreach ($this->config->layers[$layer] ?? [] as $collector) {
            $unsupported = [...$unsupported, ...$this->unsupportedTypes($collector, [...$visited, $layer])];
        }

        return array_values(array_unique($unsupported));
    }

    /**
     * @return array<string, bool> the layers $symbol belongs to, by name; false when only a private collector takes it
     */
    public function layersOf(Symbol $symbol): array
    {
        if (isset($this->resolved[$symbol->name])) {
            return $this->resolved[$symbol->name];
        }

        $layers = [];
        foreach ($this->config->layers as $layer => $collectors) {
            if ([] !== $this->unsupportedCollectors($layer)) {
                continue;
            }
            foreach ($collectors as $collector) {
                if (true === ($layers[$layer] ?? null) || !$this->satisfies($collector, $symbol, [$layer])) {
                    continue;
                }
                $layers[$layer] = true !== ($collector['private'] ?? false);
            }
        }

        return $this->resolved[$symbol->name] = $layers;
    }

    /**
     * @param array<array-key, mixed> $collector
     * @param list<string>            $visited   the layers being resolved, to stop a circular reference
     */
    public function satisfies(array $collector, Symbol $symbol, array $visited = []): bool
    {
        $value = $collector['value'] ?? null;

        return match ($collector['type'] ?? null) {
            'classLike', 'className' => \is_string($value) && $this->matches('/'.$value.'/i', $symbol->name),
            'class', 'interface', 'trait' => \is_string($value) && $collector['type'] === $symbol->kind && $this->matches('/'.$value.'/i', $symbol->name),
            'classNameRegex' => \is_string($value) && $this->matches($value, $symbol->name),
            'directory' => \is_string($value) && null !== $symbol->file && $this->matches('#'.$value.'#i', $symbol->file),
            'composer' => $this->inComposerPackages($collector, $symbol),
            'layer' => \is_string($value) && !\in_array($value, $visited, true) && $this->inLayer($value, $symbol, [...$visited, $value]),
            'bool' => $this->satisfiesBool($collector, $symbol, $visited),
            'extends', 'implements', 'uses' => \is_string($value) && $this->inherits($symbol, $collector['type'], $value),
            'inherits' => \is_string($value) && $this->inherits($symbol, null, $value),
            default => false,
        };
    }

    /**
     * @param array<array-key, mixed> $collector
     *
     * @return list<string> the namespace prefixes, ending with a backslash, a composer collector takes
     */
    public function composerNamespaces(array $collector): array
    {
        $lock = \is_string($collector['composerLockPath'] ?? null) ? $collector['composerLockPath'] : 'composer.lock';
        $lock = str_starts_with($lock, '/') ? $lock : $this->config->baseDirectory.'/'.$lock;
        $packages = array_values(array_filter((array) ($collector['packages'] ?? []), \is_string(...)));
        // Shared by the resolvers the plugin builds for each request: a rewritten lock file is read again.
        $key = $lock.'|'.(@filemtime($lock) ?: '').'|'.implode(',', $packages);
        if (isset(self::$composerNamespaces[$key])) {
            return self::$composerNamespaces[$key];
        }

        $contents = @file_get_contents($lock);
        if (false === $contents) {
            throw new \InvalidArgumentException(\sprintf('A Deptrac composer collector reads %s, which cannot be read.', $lock));
        }
        /** @var array{packages?: list<array<string, mixed>>, packages-dev?: list<array<string, mixed>>} $data */
        $data = json_decode($contents, true, flags: \JSON_THROW_ON_ERROR);
        $locked = [];
        foreach ([...$data['packages'] ?? [], ...$data['packages-dev'] ?? []] as $package) {
            if (\is_string($package['name'] ?? null)) {
                $locked[$package['name']] = $package;
            }
        }

        $namespaces = [];
        foreach ($packages as $name) {
            $package = $locked[$name] ?? throw new \InvalidArgumentException(\sprintf('A Deptrac composer collector names %s, which %s does not lock.', $name, $lock));
            // Deptrac includes the packages' autoload-dev namespaces.
            foreach (['autoload', 'autoload-dev'] as $section) {
                foreach (['psr-0', 'psr-4'] as $standard) {
                    $autoload = $package[$section] ?? null;
                    $map = \is_array($autoload) ? ($autoload[$standard] ?? null) : null;
                    foreach (\is_array($map) ? array_keys($map) : [] as $namespace) {
                        $namespaces[] = (string) $namespace;
                    }
                }
            }
        }

        return self::$composerNamespaces[$key] = $namespaces;
    }

    /**
     * @param array<array-key, mixed> $collector
     * @param list<string>            $visited
     *
     * @return list<string>
     */
    private function unsupportedTypes(array $collector, array $visited): array
    {
        $type = \is_string($collector['type'] ?? null) ? $collector['type'] : '(no type)';
        if (!\in_array($type, self::SUPPORTED, true) && (null === $this->hierarchy || !\in_array($type, self::HIERARCHY, true))) {
            return [$type];
        }
        if ('layer' === $type && \is_string($collector['value'] ?? null)) {
            return $this->unsupportedCollectors($collector['value'], $visited);
        }
        if ('bool' === $type) {
            $unsupported = [];
            foreach (['must', 'must_not'] as $part) {
                foreach ((array) ($collector[$part] ?? []) as $nested) {
                    $unsupported = [...$unsupported, ...(\is_array($nested) ? $this->unsupportedTypes($nested, $visited) : ['bool'])];
                }
            }

            return $unsupported;
        }

        return [];
    }

    /**
     * Deptrac compares the names as given: `value` is a class name, not a pattern.
     */
    private function inherits(Symbol $symbol, ?string $type, string $class): bool
    {
        $class = strtolower(ltrim($class, '\\'));
        foreach ($this->hierarchy?->inherits($symbol->name) ?? [] as [$edge, $name]) {
            if ((null === $type || $type === $edge) && $class === strtolower($name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $visited
     */
    private function inLayer(string $layer, Symbol $symbol, array $visited): bool
    {
        foreach ($this->config->layers[$layer] ?? [] as $collector) {
            if ($this->satisfies($collector, $symbol, $visited)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $collector
     * @param list<string>            $visited
     */
    private function satisfiesBool(array $collector, Symbol $symbol, array $visited): bool
    {
        foreach ((array) ($collector['must'] ?? []) as $nested) {
            if (!\is_array($nested) || !$this->satisfies($nested, $symbol, $visited)) {
                return false;
            }
        }
        foreach ((array) ($collector['must_not'] ?? []) as $nested) {
            if (\is_array($nested) && $this->satisfies($nested, $symbol, $visited)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $collector
     */
    private function inComposerPackages(array $collector, Symbol $symbol): bool
    {
        foreach ($this->composerNamespaces($collector) as $namespace) {
            if (str_starts_with($symbol->name, $namespace)) {
                return true;
            }
        }

        return false;
    }

    private function matches(string $pattern, string $subject): bool
    {
        $result = @preg_match($pattern, $subject);
        if (false === $result) {
            throw new \InvalidArgumentException(\sprintf('The Deptrac collector pattern %s is not a valid regular expression.', $pattern));
        }

        return 1 === $result;
    }
}
