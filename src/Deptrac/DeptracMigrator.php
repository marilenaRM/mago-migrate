<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

use MagoMigrate\Extension\Deptrac\DeptracLayers;
use MagoMigrate\Extension\DeptracExtension;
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
 *
 * What `mago guard` cannot check goes to the mago-migrate Deptrac plugin, which `mago analyze`
 * runs: docblock types, `instanceof`, `catch`, classes guard cannot tell apart by namespace,
 * layers selected by their inheritance, and private classes.
 */
final readonly class DeptracMigrator
{
    /** What Deptrac's analyser sees that Mago's guard does not, and the reverse, for every layer. */
    public const array NOTES = [
        'Mago does not read docblock types, `instanceof` nor `catch`, which Deptrac counts as dependencies.',
        'Deptrac also reports a parent class\'s dependencies on each subclass; Mago reports them once, on the parent.',
        'Mago checks code outside classes (functions, a file\'s own code) by its namespace; Deptrac only when a collector takes functions or files.',
    ];

    /** The same, once the plugin checks what guard does not read. */
    public const array PLUGIN_NOTES = [
        'Docblock types, `instanceof` and `catch` are checked by the mago-migrate Deptrac plugin, which `mago analyze` runs: run it with `mago guard`.',
        'Deptrac also reports a parent class\'s dependencies on each subclass; Mago reports them once, on the parent.',
        'Mago checks code outside classes (functions, a file\'s own code) by its namespace; Deptrac only when a collector takes functions or files.',
    ];

    public const string EXTENSION_HOST = 'mago-migrate-deptrac';

    private const string NOT_DEPENDERS = 'are not checked as dependers.';

    private const string PLUGIN_DEPENDERS = 'are checked as dependers by the plugin, under `mago analyze`.';

    private const string PRIVATE_NOTE = 'A private collector is read as a public one: Mago lets the layers allowed to use this one use its private classes too.';

    private const string PLUGIN_PRIVATE_NOTE = 'Guard reads a private collector as a public one; the plugin reports the other layers\' uses of its classes, under `mago analyze`.';

    public const string ONLY_DIFFERENCES = 'The differences for every layer only.';

    public const string USE_NOTE = 'Mago also reports `use` statements, which Deptrac leaves out unless its analyser types list `use`.';

    public function __construct(
        private ConfigReader $reader = new ConfigReader(),
        private SymbolScanner $scanner = new SymbolScanner(),
    ) {
    }

    /**
     * @param string|null $extension the Deptrac plugin's worker, as Mago starts it from the configuration's directory; null leaves the plugin out
     * @param string|null $pluginConfig the deptrac.yaml as the worker reads it; by default its name, next to the mago.toml
     */
    public function migrate(string $file, ?string $extension = 'vendor/bin/deptrac-extension', ?string $pluginConfig = null): Migration
    {
        $config = $this->reader->read($file);
        $plugin = null !== $extension;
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

        // The plugin reads the inheritance: layers selected by it are checked there.
        $pluginResolver = new LayerResolver($config, new NoHierarchy());
        $checked = $plugin ? array_values(array_filter(array_keys($config->layers), static fn (string $layer): bool => [] === $pluginResolver->unsupportedCollectors($layer))) : $translatable;

        $translations = [];
        foreach (array_keys($config->layers) as $layer) {
            $unsupported = $resolver->unsupportedCollectors($layer);
            $translation = match (true) {
                [] === $unsupported => $this->translate($layer, $config, $builder, $translatable, $checked, $uncovered, $canAllowList, $kinds),
                \in_array($layer, $checked, true) => new Translation('Layer '.$layer, Status::Approximate, notes: [\sprintf('Its collectors (%s) read the inheritance: the plugin checks it, under `mago analyze`.', implode(', ', $unsupported))]),
                default => Translation::missing('Layer '.$layer, \sprintf('Mago cannot select classes by these collectors: %s.', implode(', ', $plugin ? $pluginResolver->unsupportedCollectors($layer) : $unsupported))),
            };
            if ($plugin && Status::Missing !== $translation->status) {
                $translation = $translation->with(array_map(static fn (string $note): string => str_replace([self::NOT_DEPENDERS, self::PRIVATE_NOTE], [self::PLUGIN_DEPENDERS, self::PLUGIN_PRIVATE_NOTE], $note), $translation->notes), [DeptracLayers::ISSUE_CODE]);
            }
            $translations[] = $translation;
        }

        $hosts = [];
        if ($plugin) {
            $unguarded = [];
            foreach ($translatable as $layer) {
                $unguarded = [...$unguarded, ...$builder->layer($layer)->unselectable];
            }
            $untranslated = array_values(array_diff(array_keys($config->layers), $translatable));
            $hosts[self::EXTENSION_HOST] = ['command' => ['php', $extension], 'environment' => [DeptracExtension::VARIABLE => DeptracExtension::environment($pluginConfig ?? basename($config->file), array_values(array_unique($unguarded)), $untranslated)]];
        }

        $unread = [];
        if ([] !== $config->skipViolations) {
            $unread[] = \sprintf('%s, for %d %s: Mago has no exception per class; `mago-migrate deptrac --output=mago.toml` records them in a guard baseline', SkipBaseline::SKIP_NOTE, \count($config->skipViolations), 1 === \count($config->skipViolations) ? 'class' : 'classes');
        }
        if ([] !== $overlapping) {
            $unread[] = \sprintf('%d %s in more than one layer, %s among them: Deptrac checks each of its layers', \count($overlapping), 1 === \count($overlapping) ? 'class is' : 'classes are', $overlapping[0]->name);
        }

        return new Migration(
            'Deptrac configuration '.basename($config->file),
            $translations,
            $unread,
            $this->excludes($config, $files),
            array_map(fn (string $path): string => Paths::relative($config->baseDirectory, $config->absolute($path)), $config->paths),
            extensionHosts: $hosts,
            differences: [...($plugin ? self::PLUGIN_NOTES : self::NOTES), ...(\in_array('use', $config->types, true) ? [] : [self::USE_NOTE])],
        );
    }

    /**
     * @param list<string> $translatable layers whose classes Mago can select
     * @param list<string> $checked      layers checked by guard or by the plugin
     * @param list<string> $uncovered    source patterns of the code in no layer, which may depend on anything
     * @param list<string> $kinds
     */
    private function translate(string $layer, Config $config, SelectorBuilder $builder, array $translatable, array $checked, array $uncovered, bool $canAllowList, array $kinds): Translation
    {
        $target = $builder->layer($layer);
        $denied = [];
        $allowed = $target->sources;
        $notes = $target->notes;
        $unchecked = [];
        foreach (array_keys($config->layers) as $other) {
            if ($other === $layer) {
                continue;
            }
            $isAllowed = \in_array($layer, $config->allowedLayers($other), true);
            if (!\in_array($other, $translatable, true)) {
                if (!$isAllowed) {
                    $unchecked[] = \in_array($other, $checked, true)
                        ? \sprintf('Layer %s is selected by its inheritance: the plugin checks its uses of this layer, under `mago analyze`.', $other)
                        : \sprintf('Layer %s is not translated: its uses of this layer are not checked.', $other);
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
        $notes = [...$notes, ...$unchecked];

        if ([] === $denied) {
            return new Translation('Layer '.$layer, Status::Approximate, notes: [] === $unchecked ? ['No layer is denied this one: nothing to check.'] : $unchecked);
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
            $excludes[null === $covering ? Paths::relative($config->baseDirectory, $file) : Paths::relative($config->baseDirectory, $covering).'/**'] = true;
        }

        return array_keys($excludes);
    }
}
