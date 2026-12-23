<?php

declare(strict_types=1);

namespace MagoMigrate\Psalm;

use MagoMigrate\Mago\PhpVersion;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Translation;

/**
 * A psalm.xml in Mago. The issues Psalm fails on become `mago analyze` codes and `mago lint` rules
 * through IssueMapping; the other analyzer codes are ignored, in the paths where Psalm does not
 * report them.
 */
final class PsalmMigrator
{
    /**
     * The options that change what Psalm reports and have no Mago setting, with Psalm's default.
     */
    private const array UNTRANSLATED_OPTIONS = [
        'addParamDefaultToDocblockType' => false,
        'allowFileIncludes' => true,
        'allowInternalNamedArgumentCalls' => true,
        'allowNamedArgumentCalls' => true,
        'allowStringToStandInForClass' => false,
        'disableVarParsing' => false,
        'docblockPropertyTypesSealProperties' => true,
        'hideExternalErrors' => false,
        'hoistConstants' => false,
        'ignoreInternalFunctionFalseReturn' => false,
        'ignoreInternalFunctionNullReturn' => false,
        'inferPropertyTypesFromConstructor' => true,
        'memoizeMethodCallResults' => false,
        'rememberPropertyAssignmentsAfterCall' => true,
        'restrictReturnTypes' => false,
        'sealAllMethods' => true,
        'sealAllProperties' => true,
        'skipChecksOnUnresolvableIncludes' => false,
        'strictBinaryOperands' => true,
        'strictNullableComparison' => false,
        'strictOptionalCallableParams' => false,
        'useDocblockPropertyTypes' => false,
        'useDocblockTypes' => true,
        'usePhpDocMethodsWithoutMagicCall' => false,
        'usePhpDocPropertiesWithoutMagicCall' => false,
    ];

    /**
     * What Mago says of a `mixed` value under a code that is not a mixed-* one, as regular expressions.
     * Psalm has no error there when it leaves its Mixed* issues out.
     */
    private const array MIXED_PATTERNS = [
        'invalid-iterator' => 'resolved to type `(mixed|nonnull)`',
        'invalid-type-cast' => '^Casting `mixed`',
    ];

    /**
     * @param string       $source    the configuration's file name
     * @param string       $workspace absolute: the directory of the mago.toml
     * @param list<string> $includes  relative to the workspace
     * @param list<string> $magoCodes every `mago analyze` code: those Psalm has no issue for are ignored; nothing is ignored when empty
     */
    public function migrate(Config $config, string $source, string $workspace, array $includes = [], array $magoCodes = []): Migration
    {
        if ([] === $config->projectPaths) {
            throw new \InvalidArgumentException(\sprintf('%s names no file or directory in <projectFiles>.', $source));
        }
        foreach ($config->projectPaths as $path) {
            if ($path !== $workspace && !str_starts_with($path, rtrim($workspace, '/').'/')) {
                throw new \InvalidArgumentException(\sprintf('%s is outside %s: write the mago.toml in a directory that holds the code.', $path, $workspace));
            }
        }

        $levels = new IssueLevels($config);
        $translations = $silencedIssues = $users = [];
        $listed = false;
        foreach (IssueMapping::issues() as $issue) {
            if (!$levels->isLookedFor($issue)) {
                continue;
            }
            $silenced = $this->silenced($config, $levels, [$issue]);
            $codes = IssueMapping::keptCodes($issue);
            foreach ($codes as $code) {
                $silencedIssues[$code][$issue] = $silenced;
            }
            if ($silenced->everywhere) {
                continue;
            }
            $translation = IssueMapping::translation($issue, $this->relative($silenced->paths, $workspace), $config->forbiddenFunctions);
            if ([] !== $translation->lintRules) {
                $listed = $listed || $silenced->listed;
            }
            if ('MissingThrowsDocblock' === $issue) {
                $translation = $this->withExceptions($translation, $config);
            }
            $translations[] = $translation;
            foreach ($codes as $code) {
                $users[$code][] = $issue;
            }
        }

        $ignore = [] === $magoCodes ? [] : array_values(array_diff(
            array_unique([...$magoCodes, ...array_merge(...array_map(IssueMapping::keptCodes(...), IssueMapping::issues()))]),
            array_keys($users),
            IssueMapping::COMPILE_ERRORS,
        ));
        $unused = \count($ignore);
        $shared = [];
        foreach ($users as $code => $issues) {
            // Several issues share a code: it is ignored only where Psalm fails on none of them.
            $silenced = $this->silenced($config, $levels, $issues);
            $listed = $listed || $silenced->listed;
            if ([] !== $silenced->paths && !\in_array($code, IssueMapping::COMPILE_ERRORS, true)) {
                $ignore[] = ['code' => $code, 'in' => $this->relative($silenced->paths, $workspace)];
            }
            $others = array_keys(array_filter($silencedIssues[$code], static fn (SilencedPaths $issue): bool => $issue->everywhere || $issue->paths !== $silenced->paths));
            if ([] !== $others) {
                $kept = array_values(array_diff($issues, $others));
                $shared[] = \sprintf('`%s`%s: also reports %s', $code, [] === $kept ? '' : ', kept for '.self::names($kept), self::names($others));
            }
        }

        if ([] !== $magoCodes && !$config->showsMixedIssues()) {
            foreach (array_intersect_key(self::MIXED_PATTERNS, $users) as $code => $pattern) {
                $ignore[] = ['code' => $code, 'pattern' => $pattern];
            }
        }

        $overrides = [] !== array_filter($translations, static fn (Translation $translation): bool => 'MissingOverrideAttribute' === $translation->sourceRule);
        $php = $config->phpVersion ?? PhpVersion::lowest($config->directory.'/composer.json');

        return new Migration(
            'Psalm configuration '.$source,
            $translations,
            unsupported: $this->unsupported($config),
            paths: $this->relative($config->projectPaths, $workspace),
            // Psalm still reads the types of what it leaves out, as Mago does with includes.
            includes: array_values(array_unique([...$includes, ...$this->relative(array_filter([...$config->ignoredPaths, ...$config->extraPaths], file_exists(...)), $workspace)])),
            phpVersion: null !== $php && 1 === preg_match('/^\d+\.\d+/', $php, $matches) ? $matches[0] : null,
            differences: $this->differences($unused, $shared, $listed, $overrides && null !== $php && version_compare($php, '8.3', '<')),
            analyzerIgnore: $ignore,
            // Mago ranks many of these issues below an error; Psalm fails on all of them, and the rest is ignored.
            analyzerFailLevel: [] === $magoCodes ? null : 'Note',
        );
    }

    /**
     * @param list<string> $issues
     */
    private function silenced(Config $config, IssueLevels $levels, array $issues): SilencedPaths
    {
        return SilencedPaths::find(
            $config->projectPaths,
            $config->ignoredPaths,
            array_values(array_unique(array_merge(...array_map($levels->boundaries(...), $issues)))),
            static function (string $path) use ($levels, $issues): bool {
                foreach ($issues as $issue) {
                    if ($levels->isError($issue, $path)) {
                        return true;
                    }
                }

                return false;
            },
        );
    }

    private function withExceptions(Translation $translation, Config $config): Translation
    {
        return new Translation($translation->sourceRule, $translation->status, analyzerCodes: $translation->analyzerCodes, analyzerSettings: [
            ...$translation->analyzerSettings,
            ...[] === $config->ignoredHierarchies ? [] : ['unchecked-exceptions' => $config->ignoredHierarchies],
            ...[] === $config->ignoredExceptions ? [] : ['unchecked-exception-classes' => $config->ignoredExceptions],
        ], notes: $translation->notes);
    }

    /**
     * @param list<string> $shared
     *
     * @return list<string>
     */
    private function differences(int $unused, array $shared, bool $listed, bool $overrides): array
    {
        $differences = ['The table of Psalm issues was measured on the examples of Psalm\'s documentation, not on real code: Mago covers the case, it may still disagree with Psalm on your code.'];
        if (0 !== $unused) {
            $differences[] = \sprintf('Mago\'s %d other analyzer checks are ignored: Psalm has no issue for them, or does not fail on it here. Remove a code from `[analyzer] ignore` to keep it.', $unused);
        }
        $differences[] = 'What Psalm shows as `info` is ignored: it does not make Psalm fail.';
        $differences[] = 'Mago does not read `@psalm-suppress` comments: write `@mago-expect analysis:<code>` instead, or record what Mago reports in a baseline, `mago analyze --generate-baseline`.';
        if ($overrides) {
            $differences[] = 'Mago asks for `#[Override]` from PHP 8.3 only, the version that brought it; Psalm also does below.';
        }
        if ($listed) {
            $differences[] = 'An issue suppressed in a directory and reported again below it: Mago cannot make an exception to an ignored path, so the rest of the directory is listed as it is today. A file or directory added there later is not ignored: migrate again.';
        }
        if ([] !== $shared) {
            $differences[] = 'Several Psalm issues share a Mago code, which stays on while Psalm fails on one of them, though it leaves out others, in the whole project or in some paths. '.implode('; ', $shared).'.';
        }

        return $differences;
    }

    /**
     * @return list<string>
     */
    private function unsupported(Config $config): array
    {
        $unsupported = [];
        if ([] !== $config->plugins) {
            $unsupported[] = 'Plugins: '.self::names($config->plugins).'. Mago does not run Psalm\'s plugins.';
        }
        $libraryPlugins = $config->option('loadLibraryPlugins', true) ? self::libraryPlugins($config->directory.'/composer.json') : [];
        if ([] !== $libraryPlugins) {
            $unsupported[] = 'Plugins Psalm 7.48 enables on its own for the libraries of the composer.json (`loadLibraryPlugins`): '.self::names($libraryPlugins).'. Mago does not run them: it knows less of these libraries\' types.';
        }
        foreach ($config->handlers as $issue => $handler) {
            if (!IssueMapping::knows($issue)) {
                $unsupported[] = \sprintf('The handler of `%s`, which is not an issue of Psalm 7: a plugin\'s, or one Psalm removed.', $issue);
            } elseif ([] !== $handler->references) {
                $unsupported[] = \sprintf('The handler of `%s` singles out %s: Mago ignores by path or by the text of the issue. Write `{ code = "…", pattern = "…" }` in `[analyzer] ignore` once you know how Mago words it.', $issue, self::names($handler->references));
            }
        }
        foreach ($config->unsuppressible as $issue) {
            if (!\in_array($issue, IssueMapping::issues(), true)) {
                $unsupported[] = \sprintf('`%s` in `<unsuppressibleIssues>`: only the issues named one by one are translated.', $issue);
            }
        }
        foreach (self::UNTRANSLATED_OPTIONS as $option => $default) {
            if ($default !== $config->option($option, $default)) {
                $unsupported[] = \sprintf('`%s="%s"`: Mago has no such setting.', $option, $default ? 'false' : 'true');
            }
        }
        foreach ($config->otherElements as $element) {
            $unsupported[] = \sprintf('`<%s>`: %s', $element, 'stubs' === $element ? 'Mago reads PHP files that redeclare vendor code from `[source] patches`; try your stubs there.' : 'not read.');
        }
        if (null !== $config->baseline) {
            $unsupported[] = \sprintf('The baseline %s: Mago words its issues its own way. Record what Mago reports instead: `mago analyze --generate-baseline`.', $config->baseline);
        }

        return $unsupported;
    }

    /**
     * As Psalm's Config::getFirstPartyPluginClass().
     *
     * @return list<string> plugin classes
     */
    private static function libraryPlugins(string $composerJson): array
    {
        $composer = is_file($composerJson) ? json_decode((string) file_get_contents($composerJson), true) : null;
        $plugins = [];
        foreach (['require', 'require-dev'] as $section) {
            foreach (array_keys(\is_array($composer) && \is_array($composer[$section] ?? null) ? $composer[$section] : []) as $package) {
                $plugins[] = match (true) {
                    str_starts_with((string) $package, 'symfony/') && !str_starts_with((string) $package, 'symfony/polyfill-') => 'Psalm\SymfonyPsalmPlugin\Plugin',
                    'phpunit/phpunit' === $package => 'Psalm\PhpUnitPlugin\Plugin',
                    'mockery/mockery' === $package => 'Psalm\MockeryPlugin\Plugin',
                    \in_array($package, ['laravel/framework', 'orchestra/testbench'], true) => 'Psalm\LaravelPlugin\Plugin',
                    \in_array($package, ['doctrine/orm', 'doctrine/dbal', 'doctrine/collections', 'doctrine/persistence'], true) => 'Weirdan\DoctrinePsalmPlugin\Plugin',
                    default => null,
                };
            }
        }

        return array_values(array_unique(array_filter($plugins)));
    }

    /**
     * @param array<string> $paths absolute
     *
     * @return list<string>
     */
    private function relative(array $paths, string $workspace): array
    {
        $prefix = rtrim($workspace, '/').'/';

        return array_values(array_map(static fn (string $path): string => match (true) {
            $path === $workspace => '.',
            str_starts_with($path, $prefix) => substr($path, \strlen($prefix)),
            default => $path,
        }, $paths));
    }

    /**
     * @param list<string> $names
     */
    private static function names(array $names): string
    {
        return implode(', ', array_map(static fn (string $name): string => '`'.$name.'`', array_values(array_unique($names))));
    }
}
