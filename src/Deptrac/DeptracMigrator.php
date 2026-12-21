<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * Translates a Deptrac configuration into `mago guard` dependency restrictions.
 *
 * Deptrac allows by default: only a dependency from one layer onto another the ruleset does
 * not list is a violation, and code outside every layer may depend on anything. Mago's
 * perimeter rules are allowlists, but its restrictions forbid a dependency from given
 * namespaces and allow the rest: each layer becomes one restriction per selector, denied to
 * the layers that may not use it.
 */
final readonly class DeptracMigrator
{
    /** What Deptrac's analyser sees that Mago's guard does not, and the reverse, for every layer. */
    public const array NOTES = [
        'Mago does not read docblock types, `instanceof` nor `catch`, which Deptrac counts as dependencies.',
        'Deptrac also reports a parent class\'s dependencies on each subclass; Mago reports them once, on the parent.',
        'Mago checks code outside classes (functions, a file\'s own code) by its namespace; Deptrac only when a collector takes functions or files.',
    ];

    public const string ONLY_DIFFERENCES = 'The differences for every layer only.';

    public const string USE_NOTE = 'Mago also reports `use` statements, which Deptrac leaves out unless its analyser types list `use`.';

    public function __construct(
        private ConfigReader $reader = new ConfigReader(),
        private SymbolScanner $scanner = new SymbolScanner(),
    ) {
    }

    public function migrate(string $file): Migration
    {
        $config = $this->reader->read($file);
        [$symbols, $files, $namespaces] = $this->scanner->scan($config);
        $resolver = new LayerResolver($config);
        $builder = new SelectorBuilder($resolver, $config, $symbols);

        $translatable = array_values(array_filter(array_keys($config->layers), static fn (string $layer): bool => [] === $resolver->unsupportedCollectors($layer)));
        $outside = $builder->symbols(array_values(array_filter($symbols, static fn (Symbol $symbol): bool => [] === $resolver->layersOf($symbol))));
        $uncovered = $outside->sources;
        // Code outside any class (a Symfony service configuration, a functions file) is in no layer either.
        $classNamespaces = array_fill_keys(array_map(static fn (Symbol $symbol): string => $symbol->namespace(), $symbols), true);
        foreach ($namespaces as $namespace) {
            if (!isset($classNamespaces[$namespace])) {
                $uncovered[] = '' === $namespace ? '@global' : $namespace.'*';
            }
        }
        $overlapping = array_values(array_filter($symbols, static fn (Symbol $symbol): bool => \count($resolver->layersOf($symbol)) > 1));
        // `class-like` covers attributes too. Deptrac counts function calls only with its function_call type.
        $kinds = \in_array('function_call', $config->types, true) ? ['class-like', 'function'] : ['class-like'];

        // An allowlist only holds when every class sits in one layer Mago can select as a
        // depender, or in none: any other class would be denied everything.
        $canAllowList = [] === $overlapping && \count($translatable) === \count($config->layers) && [] === $outside->unselectable;
        foreach ($translatable as $layer) {
            $canAllowList = $canAllowList && [] === $builder->layer($layer)->unselectable;
        }

        $translations = [];
        foreach (array_keys($config->layers) as $layer) {
            $unsupported = $resolver->unsupportedCollectors($layer);
            $translations[] = [] === $unsupported
                ? $this->translate($layer, $config, $builder, $translatable, $uncovered, $canAllowList, $kinds)
                : Translation::missing('Layer '.$layer, \sprintf('Mago cannot select classes by these collectors: %s.', implode(', ', $unsupported)));
        }

        $unread = [];
        if ([] !== $config->skipViolations) {
            $unread[] = \sprintf('skip_violations, for %d %s: Mago has no exception per class; record them in a baseline with `mago guard --generate-baseline`', \count($config->skipViolations), 1 === \count($config->skipViolations) ? 'class' : 'classes');
        }
        if ([] !== $overlapping) {
            $unread[] = \sprintf('%d %s in more than one layer, %s among them: Deptrac checks each of its layers', \count($overlapping), 1 === \count($overlapping) ? 'class is' : 'classes are', $overlapping[0]->name);
        }

        return new Migration(
            'Deptrac configuration '.basename($config->file),
            $translations,
            $unread,
            $this->excludes($config, $files),
            array_map(fn (string $path): string => $this->relative($config->baseDirectory, $config->absolute($path)), $config->paths),
            differences: [...self::NOTES, ...(\in_array('use', $config->types, true) ? [] : [self::USE_NOTE])],
        );
    }

    /**
     * @param list<string> $translatable layers whose classes Mago can select
     * @param list<string> $uncovered    source patterns of the code in no layer, which may depend on anything
     * @param list<string> $kinds
     */
    private function translate(string $layer, Config $config, SelectorBuilder $builder, array $translatable, array $uncovered, bool $canAllowList, array $kinds): Translation
    {
        $target = $builder->layer($layer);
        $denied = [];
        $allowed = $target->sources;
        $notes = $target->notes;
        foreach (array_keys($config->layers) as $other) {
            if ($other === $layer) {
                continue;
            }
            $isAllowed = \in_array($layer, $config->allowedLayers($other), true);
            if (!\in_array($other, $translatable, true)) {
                if (!$isAllowed) {
                    $notes[] = \sprintf('Layer %s is not translated: its uses of this layer are not checked.', $other);
                }

                continue;
            }
            if ($isAllowed) {
                $allowed = [...$allowed, ...$builder->layer($other)->sources];
            } else {
                $denied = [...$denied, ...$builder->layer($other)->sources];
            }
        }
        $denied = array_values(array_unique($denied));

        if ([] === $denied) {
            return new Translation('Layer '.$layer, Status::Approximate, notes: ['No layer is denied this one: nothing to check.']);
        }
        if ([] === $target->targets) {
            return Translation::missing('Layer '.$layer, 'No class takes this layer today, so nothing selects it: run the migration again once one does.');
        }

        $allowed = array_values(array_unique([...$allowed, ...$uncovered]));
        $constraint = $canAllowList && \count($allowed) < \count($denied) ? ['allow-from' => $allowed] : ['deny-from' => $denied];
        if (isset($constraint['allow-from'])) {
            $notes[] = 'Written as the namespaces allowed to use it: a namespace added later must be added to them.';
        }

        $restrictions = [];
        foreach ($target->targets as $selector) {
            $restrictions[] = ['dependency' => $selector, ...$constraint, 'kinds' => $kinds, 'reason' => \sprintf('Deptrac layer %s.', $layer)];
        }

        return new Translation('Layer '.$layer, Status::Approximate, notes: [] === $notes ? [self::ONLY_DIFFERENCES] : array_values(array_unique($notes)), guardRestrictions: $restrictions);
    }

    /**
     * The files Deptrac leaves out, relative to its configuration: a directory under it whose
     * PHP files are all left out becomes `directory/**`. Mago ignores a glob that climbs out of
     * its workspace, so files outside it are listed one by one.
     *
     * @param array<string, bool> $files whether each file is left out, by real path
     *
     * @return list<string>
     */
    private function excludes(Config $config, array $files): array
    {
        $prefix = rtrim($config->baseDirectory, '/').'/';
        $directories = [];
        foreach ($files as $file => $excluded) {
            $directory = \dirname($file);
            while (str_starts_with($directory.'/', $prefix) && $directory.'/' !== $prefix) {
                $directories[$directory] = ($directories[$directory] ?? true) && $excluded;
                $directory = \dirname($directory);
            }
        }

        $excludes = [];
        foreach ($files as $file => $excluded) {
            if (!$excluded) {
                continue;
            }
            // The outermost directory left out whole.
            $covering = null;
            for ($directory = \dirname($file); isset($directories[$directory]); $directory = \dirname($directory)) {
                if ($directories[$directory]) {
                    $covering = $directory;
                }
            }
            $excludes[null === $covering ? $this->relative($config->baseDirectory, $file) : $this->relative($config->baseDirectory, $covering).'/**'] = true;
        }

        return array_keys($excludes);
    }

    /**
     * @param string $path an absolute path, as is $directory
     */
    private function relative(string $directory, string $path): string
    {
        $from = array_values(array_filter(explode('/', $directory), static fn (string $part): bool => '' !== $part));
        $to = array_values(array_filter(explode('/', $path), static fn (string $part): bool => '' !== $part));
        $common = 0;
        while (isset($from[$common], $to[$common]) && $from[$common] === $to[$common]) {
            ++$common;
        }

        return implode('/', [...array_fill(0, \count($from) - $common, '..'), ...\array_slice($to, $common)]) ?: '.';
    }
}
