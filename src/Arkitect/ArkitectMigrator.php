<?php

declare(strict_types=1);

namespace MagoMigrate\Arkitect;

use Arkitect\Expression\Expression;
use Arkitect\Expression\ForClasses\DependsOnlyOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotHaveDependencyOutsideNamespace;
use Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespaces;
use MagoMigrate\Deptrac\Paths;
use MagoMigrate\Extension\Arkitect\ArkitectRules;
use MagoMigrate\Extension\ArkitectExtension;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * Translates a phpArkitect configuration into `mago guard` rules and the mago-migrate phpArkitect
 * plugin, which `mago analyze` runs.
 *
 * A dependency rule on classes selected by namespace becomes guard rules: `NotDependsOnTheseNamespaces`
 * a restriction denying the namespaces to the selected ones, `DependsOnlyOnTheseNamespaces` and
 * `NotHaveDependencyOutsideNamespace` perimeter rules, which permit only what they list. Guard does
 * not read docblocks, `instanceof`, `catch` nor typed constants, which phpArkitect counts: the
 * plugin reports those. Any other rule is checked by the plugin, which runs phpArkitect's own
 * expressions on the classes as Mago reads them.
 */
final readonly class ArkitectMigrator
{
    public const string EXTENSION_HOST = 'mago-migrate-phparkitect';

    /** Expressions the plugin evaluates on exactly what phpArkitect reads of a class: the fixtures prove each. */
    public const array PLUGIN_EQUIVALENT = [
        DependsOnlyOnTheseNamespaces::class,
        NotDependsOnTheseNamespaces::class,
        NotHaveDependencyOutsideNamespace::class,
        ResideInOneOfTheseNamespaces::class,
        \Arkitect\Expression\ForClasses\ResideInOneOfTheseNamespacesExactly::class,
        \Arkitect\Expression\ForClasses\NotResideInTheseNamespaces::class,
        \Arkitect\Expression\ForClasses\NotResideInOneOfTheseNamespacesExactly::class,
        \Arkitect\Expression\ForClasses\MatchOneOfTheseNames::class,
        \Arkitect\Expression\ForClasses\HaveNameMatching::class,
        \Arkitect\Expression\ForClasses\NotHaveNameMatching::class,
        \Arkitect\Expression\ForClasses\Extend::class,
        \Arkitect\Expression\ForClasses\NotExtend::class,
        \Arkitect\Expression\ForClasses\Implement::class,
        \Arkitect\Expression\ForClasses\NotImplement::class,
        \Arkitect\Expression\ForClasses\HaveTrait::class,
        \Arkitect\Expression\ForClasses\NotHaveTrait::class,
        \Arkitect\Expression\ForClasses\HaveAttribute::class,
        \Arkitect\Expression\ForClasses\NotHaveAttribute::class,
        \Arkitect\Expression\ForClasses\IsFinal::class,
        \Arkitect\Expression\ForClasses\IsNotFinal::class,
        \Arkitect\Expression\ForClasses\IsAbstract::class,
        \Arkitect\Expression\ForClasses\IsNotAbstract::class,
        \Arkitect\Expression\ForClasses\IsReadonly::class,
        \Arkitect\Expression\ForClasses\IsNotReadonly::class,
        \Arkitect\Expression\ForClasses\IsInterface::class,
        \Arkitect\Expression\ForClasses\IsNotInterface::class,
        \Arkitect\Expression\ForClasses\IsTrait::class,
        \Arkitect\Expression\ForClasses\IsNotTrait::class,
        \Arkitect\Expression\ForClasses\IsEnum::class,
        \Arkitect\Expression\ForClasses\IsNotEnum::class,
    ];

    /** What sets guard apart from phpArkitect for every dependency rule it takes. */
    public const string GUARD_EXTRA = 'Mago also reports `use` statements and static property reads (`Foo::$bar`), which phpArkitect does not count, and the native type of a property whose `@var` docblock names a class, which phpArkitect takes in its place.';

    public const string GUARD_PLUGIN = 'Docblock types, `instanceof`, `catch` and typed constants, which guard does not read, are checked by the plugin, under `mago analyze`.';

    public const string GUARD_MISSING = 'Mago does not read docblock types, `instanceof`, `catch` nor typed constants, which phpArkitect counts.';

    public const string NATIVE = 'PHP\'s own classes are permitted from Mago\'s list of built-ins (`@native`); phpArkitect leaves out the classes PHP has loaded.';

    public const string OWN_NAMESPACE = 'Each class may use its own namespace: one perimeter rule per namespace found today; a namespace added later takes its parent\'s rule until the migration runs again.';

    public const string CLASS_SETS = 'Guard checks every class of the Mago paths; this rule\'s class set takes fewer.';

    public const string USE_NOTE = 'Mago reports `use` statements, which phpArkitect leaves out.';

    public function __construct(
        private ConfigLoader $loader = new ConfigLoader(),
    ) {
    }

    /**
     * @param string|null $extension    the plugin's worker, as Mago starts it from the directory of the mago.toml; null leaves the plugin out
     * @param string|null $pluginConfig the phparkitect.php as the worker reads it; by default its path from the workspace
     * @param string|null $workspace    the directory of the mago.toml, which Mago runs from, by real path: Mago's paths are relative to it; by default the configuration's
     */
    public function migrate(string $file, ?string $extension = 'vendor/bin/phparkitect-extension', ?string $pluginConfig = null, ?string $workspace = null): Migration
    {
        $config = $this->loader->load($file);
        $workspace ??= $config->directory();
        $plugin = null !== $extension;
        $index = new ClassIndex($config->files());
        $narrowSets = \count(array_unique(array_map(static fn (RuleSet $set): string => implode("\0", $set->directories), $config->sets))) > 1;

        $translations = [];
        /** @var array<int, list<int>> $guarded should indices guard checks, by rule */
        $guarded = [];
        /** @var array<string, int> $claimed perimeter rule namespaces, by the rule that set them */
        $claimed = [];
        foreach ($config->rules() as $rule) {
            $sources = $this->selectedNamespaces($rule);
            $restrictions = [];
            $perimeter = [];
            $notes = [];
            $pluginShoulds = [];
            foreach ($rule->shoulds as $position => $should) {
                $guard = null === $sources ? null : $this->guard($rule, $should, $sources, $index, $claimed);
                if (null === $guard) {
                    $pluginShoulds[] = $should;

                    continue;
                }
                $guarded[$rule->index][] = $position;
                [$newRestrictions, $newRules, $newNotes] = $guard;
                $restrictions = [...$restrictions, ...$newRestrictions];
                $perimeter = [...$perimeter, ...$newRules];
                $notes = [...$notes, ...$newNotes];
                foreach ($newRules as $perimeterRule) {
                    $claimed[$perimeterRule['namespace']] = $rule->index;
                }
            }

            $label = $rule->label();
            if ([] === $restrictions && [] === $perimeter && !$plugin) {
                $translations[] = Translation::missing($label, 'Mago guard selects dependers by namespace only and reads no class structure: the plugin checks this rule.');

                continue;
            }

            $guardTook = [] !== $restrictions || [] !== $perimeter;
            if ($guardTook) {
                $notes = [self::GUARD_EXTRA, ...$notes, $plugin ? self::GUARD_PLUGIN : self::GUARD_MISSING];
                if ($narrowSets) {
                    $notes[] = self::CLASS_SETS;
                }
            }
            if (!$plugin && [] !== $pluginShoulds) {
                $notes[] = \sprintf('Mago checks no %s: keep phpArkitect for it.', implode(', ', array_map(self::shortName(...), $pluginShoulds)));
            }
            $unverified = array_values(array_filter([...$rule->thats, ...$pluginShoulds], static fn (Expression $expression): bool => !\in_array($expression::class, self::PLUGIN_EQUIVALENT, true)));
            foreach ($unverified as $expression) {
                $notes[] = \sprintf('%s is run by the plugin as phpArkitect runs it, on the classes as Mago reads them; no fixture proves it.', self::shortName($expression));
            }
            $status = $guardTook || [] !== $unverified || !$plugin ? Status::Approximate : Status::Equivalent;
            $translations[] = new Translation(
                $label,
                $status,
                notes: array_values(array_unique($notes)),
                extensionCodes: $plugin ? [ArkitectRules::ISSUE_CODE] : [],
                guardRestrictions: $restrictions,
                guardRules: $perimeter,
            );
        }

        $defaults = [];
        if ([] !== $claimed) {
            foreach ($this->roots($index) as $root) {
                if (!isset($claimed[$root])) {
                    $defaults[] = ['namespace' => $root, 'permit' => ['@all'], 'reason' => 'Not checked by phpArkitect.'];
                }
            }
        }

        $hosts = [];
        if ($plugin) {
            $hosts[self::EXTENSION_HOST] = ['command' => ['php', $extension], 'environment' => [ArkitectExtension::VARIABLE => ArkitectExtension::environment($pluginConfig ?? Paths::relative($workspace, $config->file), $guarded)]];
        }

        $unsupported = [];
        if (is_file($config->directory().'/'.ArkitectBaseline::FILE)) {
            $unsupported[] = ArkitectBaseline::FILE.': `mago-migrate phparkitect --output=mago.toml` records it in a guard baseline and the plugin';
        }

        $directories = array_values(array_unique(array_merge(...array_map(static fn (RuleSet $set): array => $set->directories, $config->sets))));

        return new Migration(
            'phpArkitect configuration '.basename($config->file),
            $translations,
            $unsupported,
            Paths::excludes($workspace, $this->leftOut($directories, $config->files())),
            array_map(static fn (string $directory): string => Paths::relative($workspace, $directory), $directories),
            extensionHosts: $hosts,
            perimeterDefaults: $defaults,
        );
    }

    /**
     * The namespaces guard can select the rule's classes by: a single `that` naming namespaces.
     *
     * @return list<string>|null
     */
    private function selectedNamespaces(Rule $rule): ?array
    {
        if ([] !== $rule->except || 1 !== \count($rule->thats) || !$rule->thats[0] instanceof ResideInOneOfTheseNamespaces) {
            return null;
        }
        return $this->plainAll(ConfigLoader::strings($rule->thats[0], 'namespaces'));
    }

    /**
     * @param list<string>       $sources the namespaces of the classes the rule selects
     * @param array<string, int> $claimed
     *
     * @return array{list<array<string, string|list<string>>>, list<array{namespace: string, permit: list<string|array{path: string, kinds: list<string>}>, reason: string}>, list<string>}|null restrictions, perimeter rules and notes, or null when guard cannot check it
     */
    private function guard(Rule $rule, Expression $should, array $sources, ClassIndex $index, array $claimed): ?array
    {
        if ($should instanceof NotDependsOnTheseNamespaces) {
            $denied = $this->plainAll(ConfigLoader::strings($should, 'namespaces'));
            $excluded = $this->plainAll(ConfigLoader::strings($should, 'exclude'));
            // A restriction cannot be lifted for part of what it denies.
            if (null === $denied || null === $excluded || $this->overlap($denied, $excluded)) {
                return null;
            }
            $restrictions = [];
            foreach ($denied as $namespace) {
                foreach (self::selectors($namespace) as $selector) {
                    $restrictions[] = ['dependency' => $selector, 'deny-from' => array_map(static fn (string $source): string => $source.'\\', $sources), 'kinds' => ['class-like'], 'reason' => $rule->tag()];
                }
            }

            return [$restrictions, [], []];
        }

        $ownNamespace = $should instanceof DependsOnlyOnTheseNamespaces;
        if ($ownNamespace) {
            $permitted = [...ConfigLoader::strings($should, 'namespaces'), ...ConfigLoader::strings($should, 'exclude')];
        } elseif ($should instanceof NotHaveDependencyOutsideNamespace) {
            $permitted = [...ConfigLoader::strings($should, 'namespace'), ...ConfigLoader::strings($should, 'externalDependenciesToExclude')];
        } else {
            return null;
        }
        $permitted = $this->plainAll($permitted);
        if (null === $permitted) {
            return null;
        }

        // Perimeter rules take the most specific one: one depender namespace, one rule.
        $namespaces = [];
        foreach ($sources as $source) {
            $namespaces[] = $source;
            if ($ownNamespace) {
                foreach ($index->classNamespaces() as $namespace) {
                    if (str_starts_with($namespace, $source.'\\')) {
                        $namespaces[] = $namespace;
                    }
                }
            }
        }
        // Another should of the same rule counts too: Mago would apply one of the two only.
        foreach ($namespaces as $namespace) {
            foreach (array_keys($claimed) as $other) {
                if ($this->overlap([$namespace], [rtrim($other, '\\')])) {
                    return null;
                }
            }
        }

        $paths = [];
        foreach ($permitted as $namespace) {
            $paths = [...$paths, ...self::selectors($namespace)];
        }
        $rules = [];
        foreach (array_values(array_unique($namespaces)) as $namespace) {
            $permit = [...$paths, ...($ownNamespace ? [$namespace.'\\*'] : []), '@native', ['path' => '@all', 'kinds' => ['function', 'constant']]];
            $rules[] = ['namespace' => $namespace.'\\', 'permit' => array_values(array_unique($permit, \SORT_REGULAR)), 'reason' => $rule->tag()];
        }

        return [[], $rules, $ownNamespace ? [self::NATIVE, self::OWN_NAMESPACE] : [self::NATIVE]];
    }

    /**
     * A plain pattern names a class and every class under it as a namespace.
     *
     * @return list<string>
     */
    private static function selectors(string $name): array
    {
        return [$name, $name.'\\**'];
    }

    /**
     * Patterns with no wildcard, their trailing separator taken off; null if any has one, or a
     * leading separator, which phpArkitect never matches.
     *
     * @param list<string> $patterns
     *
     * @return list<string>|null
     */
    private function plainAll(array $patterns): ?array
    {
        $plain = [];
        foreach ($patterns as $pattern) {
            if (1 !== preg_match('/^[A-Za-z0-9_\x80-\xff]+(\\\\[A-Za-z0-9_\x80-\xff]+)*\\\\?$/', $pattern)) {
                return null;
            }
            $plain[] = rtrim($pattern, '\\');
        }

        return $plain;
    }

    /**
     * Whether a name of one list is, or holds, or sits under, a name of the other.
     *
     * @param list<string> $names
     * @param list<string> $others
     */
    private function overlap(array $names, array $others): bool
    {
        foreach ($names as $name) {
            foreach ($others as $other) {
                // phpArkitect compares namespaces case-sensitively.
                if ($name === $other || str_starts_with($name, $other.'\\') || str_starts_with($other, $name.'\\')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<string> a perimeter namespace for every top-level namespace of the code
     */
    private function roots(ClassIndex $index): array
    {
        $roots = [];
        foreach ($index->namespaces() as $namespace) {
            $roots['' === $namespace ? '@global' : explode('\\', $namespace)[0].'\\'] = true;
        }

        return array_keys($roots);
    }

    /**
     * @param list<string> $directories
     * @param list<string> $files the files phpArkitect reads
     *
     * @return array<string, bool> whether each PHP file of the directories is left out, by real path
     */
    private function leftOut(array $directories, array $files): array
    {
        $read = array_fill_keys($files, true);
        $all = [];
        foreach ($directories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS));
            foreach ($iterator as $file) {
                \assert($file instanceof \SplFileInfo);
                if ('php' === $file->getExtension()) {
                    $path = $file->getRealPath() ?: $file->getPathname();
                    $all[$path] = !isset($read[$path]);
                }
            }
        }

        return $all;
    }

    private static function shortName(Expression $expression): string
    {
        return substr(strrchr('\\'.$expression::class, '\\') ?: $expression::class, 1);
    }
}
