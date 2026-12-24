<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * A PHPStan configuration in Mago. The rules of its level become `mago analyze`'s own checks,
 * through LevelMapping: Rust speed, other codes. Its custom rules run unchanged inside
 * `mago analyze`, through mago-phpstan-bridge, at PHP speed. mago-symfony takes over
 * phpstan-symfony, mago-phpunit phpstan-phpunit, and extensions of mago-migrate phpstan-doctrine and dead-code-detector;
 * the other phpstan/* extensions are listed as not migrated.
 */
final readonly class PhpstanMigrator
{
    public const string EXTENSION_HOST = 'phpstan';

    /** The Mago extensions that take over a PHPStan one, by the name of their extension host. */
    public const array COUNTERPARTS = [
        SymfonyExtension::EXTENSION_HOST => SymfonyExtension::class,
        PhpunitExtension::EXTENSION_HOST => PhpunitExtension::class,
        DoctrineExtension::EXTENSION_HOST => DoctrineExtension::class,
        DeadCodeExtension::EXTENSION_HOST => DeadCodeExtension::class,
    ];

    /** Mago prefixes the issue codes of the bridge's analyzer plugin with its identifier. */
    public const string CODE_PREFIX = 'phpstan-bridge/';

    public const string CONFIG_VARIABLE = 'MAGO_PHPSTAN_CONFIG';

    public function __construct(
        private LevelMapping $mapping = new LevelMapping(),
    ) {
    }

    /**
     * @param BridgeListing|null $listing  what the bridge runs; null when it is not installed
     * @param list<string>       $paths    relative to the workspace; PHPStan's own paths when empty
     * @param list<string>       $includes relative to the workspace
     * @param string|null        $worker   the bridge's worker.php, as Mago starts it: relative to the mago.toml's directory, or absolute
     * @param string             $config   the PHPStan configuration, as the worker reads it: relative to its working directory, or absolute
     * @param string|null        $workingDirectory where Mago starts the worker; the mago.toml's directory when null
     * @param array<string, string> $counterparts the workers of the Mago extensions of COUNTERPARTS the project has, by host name, written as $worker is
     * @param list<string>       $magoCodes every `mago analyze` code: those no translation needs are ignored; nothing is ignored when empty
     */
    public function migrate(Parameters $parameters, ?BridgeListing $listing, string $workspace, ?string $worker, string $config, array $paths = [], array $includes = [], ?string $workingDirectory = null, array $magoCodes = [], array $counterparts = []): Migration
    {
        $translations = null === $parameters->level ? [] : $this->mapping->translations($parameters->level, $parameters->flags, $parameters->treatPhpDocTypesAsCertain);
        $unsupported = [];
        $differences = [];

        if (null !== $listing) {
            foreach ($listing->bridged as $rule) {
                $translations[] = new Translation($rule, Status::Bridged, analyzerCodes: [self::CODE_PREFIX.'*'], notes: ['Runs unchanged inside `mago analyze`.']);
            }
            foreach ($listing->skipped as $rule => $reason) {
                // The bridge's own criterion: PHPStan's rules and its phpstan/* extensions' live in its namespace.
                if (!str_starts_with($rule, 'PHPStan\\') && !(DeadCodeExtension::RULE === $rule && null !== $parameters->deadCode)) {
                    $translations[] = Translation::missing($rule, \sprintf('mago-phpstan-bridge leaves it out: %s.', $reason));
                }
            }
        } else {
            $unsupported[] = 'Custom rules: mago-phpstan-bridge is not installed, which runs them inside `mago analyze`.';
        }
        $extensions = [];
        foreach (self::COUNTERPARTS as $name => $class) {
            $extension = $class::of($parameters, $listing, $counterparts[$name] ?? null);
            if (null === $extension) {
                continue;
            }
            $extensions[$name] = $extension;
            $translations = [...$translations, ...$extension->translations()];
            if (!isset($counterparts[$name])) {
                $unsupported[] = $class::recommendation();
            }
        }
        foreach ($parameters->otherExtensions as $extension) {
            $unsupported[] = \sprintf('`%s`: neither its rules nor its types are translated.', $extension);
        }
        if (null === $parameters->level) {
            // Without a level, PHPStan runs the rules the configuration lists, its own among them: the level table cannot tell which.
            $translations[] = Translation::missing('PHPStan\'s own rules', 'The configuration sets no level: the PHPStan rules it lists under `rules` are not translated.');
        }

        $used = array_values(array_unique(array_merge(...array_map(static fn (Translation $translation): array => $translation->analyzerCodes, $translations))));
        // Only a level says what PHPStan reports, hence what to leave out.
        $ignore = null === $parameters->level ? [] : array_values(array_diff($magoCodes, $used));
        if ([] !== $ignore) {
            $differences[] = \sprintf('Mago\'s %d other analyzer checks are ignored: no PHPStan rule of this level matches them. Remove a code from `[analyzer] ignore` to keep it.', \count($ignore));
        }
        [$ignoreErrors, $notTranslated] = $this->ignoreErrors($parameters, $workspace, array_keys(array_intersect_key($extensions, $counterparts)));
        if (0 !== $notTranslated) {
            $unsupported[] = \sprintf('%d `ignoreErrors` entries, matched by message or by an identifier without `mago analyze` codes: Mago words its issues its own way. Record what Mago reports in a baseline instead: `mago analyze --generate-baseline`.', $notTranslated);
        }
        if ([] !== $ignoreErrors) {
            $differences[] = 'An `ignoreErrors` entry by identifier ignores the identifier\'s Mago codes: a code another identifier shares is ignored for both.';
        }
        if ($parameters->reportUnmatchedIgnoredErrors && [] !== $parameters->ignoreErrors) {
            $differences[] = 'Mago does not report an `ignore` entry that matches nothing, as PHPStan\'s reportUnmatchedIgnoredErrors does.';
        }
        if (null !== $parameters->level) {
            $differences[] = 'Mago does not read `@phpstan-ignore` comments: write `@mago-expect analysis:<code>` instead.';
            if (!$parameters->treatPhpDocTypesAsCertain) {
                $differences[] = 'treatPhpDocTypesAsCertain is off: the conditions Mago finds redundant from PHPDoc types alone (`redundant-condition-given-docblock-type`, `docblock-type-contradiction`) are ignored.';
            }
        }

        $hosts = [];
        // Without custom rules, nothing for the bridge to run: Mago need not start PHP.
        if (null !== $listing && [] !== $listing->bridged && null !== $worker) {
            $host = ['command' => ['php', $worker], 'environment' => [self::CONFIG_VARIABLE => $config]];
            if (null !== $workingDirectory) {
                $host['workingDirectory'] = $workingDirectory;
            }
            $hosts[self::EXTENSION_HOST] = $host;
        }

        $relative = static fn (string $path): string => self::relative($path, $workspace);
        // Mago starts a worker in the mago.toml's directory, taken to be the workspace, unless told otherwise.
        $extensionIgnore = [];
        $lintDefaults = [];
        foreach ($extensions as $name => $extension) {
            $host = $extension->host($relative, $workingDirectory);
            if (null !== $host) {
                $hosts[$name] = $host;
            }
            $extensionIgnore = [...$extensionIgnore, ...$extension->ignoredCodes()];
            $lintDefaults = [...$lintDefaults, ...$extension->lintDefaults()];
            $differences = [...$differences, ...$extension->differences()];
        }
        // PHPStan still knows the classes of an excluded file, through the autoloader; Mago's excludes
        // take them out of its codebase. A file or directory is read for its types instead, as vendor is.
        $existing = array_values(array_filter($parameters->excludePaths, static fn (string $path): bool => file_exists($path)));
        $patterns = array_values(array_diff($parameters->excludePaths, $existing));

        return new Migration(
            'PHPStan configuration '.basename($config),
            $translations,
            unsupported: $unsupported,
            excludes: array_map(self::glob(...), $patterns),
            paths: [] !== $paths ? $paths : array_map($relative, [] !== $parameters->paths ? $parameters->paths : $listing->paths ?? []),
            includes: [...$includes, ...array_map($relative, $existing)],
            extensionHosts: $hosts,
            differences: $differences,
            analyzerIgnore: [...$ignore, ...$extensionIgnore, ...$ignoreErrors],
            // Mago ranks some of these issues below an error; PHPStan fails on all of them, and the rest is ignored.
            analyzerFailLevel: [] === $ignore ? null : 'Note',
            lintDefaults: $lintDefaults,
        );
    }

    /**
     * PHPStan's ignoreErrors by identifier become `[analyzer] ignore` entries for the identifier's
     * Mago codes, in the same paths; those by message cannot be translated.
     *
     * @param list<key-of<self::COUNTERPARTS>> $counterparts the Mago extensions that run
     *
     * @return array{list<string|array<string, string|list<string>>>, int} the entries, and how many could not be translated
     */
    private function ignoreErrors(Parameters $parameters, string $workspace, array $counterparts): array
    {
        $entries = [];
        $notTranslated = 0;
        foreach ($parameters->ignoreErrors as $error) {
            if (\is_string($error) || isset($error['message']) || isset($error['messages'])) {
                ++$notTranslated;

                continue;
            }

            $identifiers = [...isset($error['identifier']) ? [$error['identifier']] : [], ...$error['identifiers'] ?? []];
            $paths = array_map(static fn (string $path): string => self::glob(self::relative($path, $workspace)), [...isset($error['path']) ? [$error['path']] : [], ...$error['paths'] ?? []]);
            $codes = [];
            foreach ($identifiers as $identifier) {
                $codes = [...$codes, ...$this->mapping->codesFor($identifier, $parameters->level ?? LevelMapping::MAX, $parameters->flags, $parameters->treatPhpDocTypesAsCertain), ...self::counterpartCodes($identifier, $counterparts)];
            }
            if ([] === $codes) {
                ++$notTranslated;

                continue;
            }
            foreach (array_values(array_unique($codes)) as $code) {
                $entries[] = [] === $paths ? $code : ['code' => $code, 'in' => $paths];
            }
        }

        return [$entries, $notTranslated];
    }

    /**
     * @param list<key-of<self::COUNTERPARTS>> $counterparts the Mago extensions that run
     *
     * @return list<string> their `mago analyze` codes for a PHPStan identifier
     */
    public static function counterpartCodes(string $identifier, array $counterparts): array
    {
        return array_merge(...array_map(static fn (string $name): array => self::COUNTERPARTS[$name]::codesFor($identifier), $counterparts));
    }

    /**
     * A PHPStan path pattern as Mago reads it: PHPStan matches with fnmatch, where `*` crosses
     * directories, Mago with globs, where only `**` does.
     */
    private static function glob(string $pattern): string
    {
        return (string) preg_replace('/(?<!\*)\*(?!\*)/', '**', $pattern);
    }

    /**
     * A path as a mago.toml at the workspace root writes it: relative when inside the workspace.
     */
    public static function relative(string $path, string $workspace): string
    {
        $prefix = rtrim($workspace, '/').'/';

        return str_starts_with($path, $prefix) ? substr($path, \strlen($prefix)) : $path;
    }
}
