<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * A PHPStan configuration's custom rules run unchanged inside `mago analyze`, through
 * mago-phpstan-bridge. PHPStan's own rules, those of its levels and of its phpstan/* extensions,
 * have no one-to-one Mago counterpart: `mago analyze` has its own checks, under its own codes.
 */
final readonly class PhpstanMigrator
{
    public const string EXTENSION_HOST = 'phpstan';

    /** Mago prefixes the issue codes of the bridge's analyzer plugin with its identifier. */
    public const string CODE_PREFIX = 'phpstan-bridge/';

    public const string CONFIG_VARIABLE = 'MAGO_PHPSTAN_CONFIG';

    /**
     * @param list<string> $paths    relative to the workspace; PHPStan's own paths when empty
     * @param list<string> $includes relative to the workspace
     * @param string       $worker   the bridge's worker.php, as Mago starts it: relative to the mago.toml's directory, or absolute
     * @param string       $config   the PHPStan configuration, as the worker reads it: relative to its working directory, or absolute
     * @param string|null  $workingDirectory where Mago starts the worker; the mago.toml's directory when null
     */
    public function migrate(BridgeListing $listing, string $workspace, string $worker, string $config, array $paths = [], array $includes = [], ?string $workingDirectory = null): Migration
    {
        $translations = [];
        foreach ($listing->bridged as $rule) {
            $translations[] = new Translation($rule, Status::Bridged, analyzerCodes: [self::CODE_PREFIX.'*'], notes: ['Runs unchanged inside `mago analyze`.']);
        }

        foreach ($listing->skipped as $rule => $reason) {
            // The bridge's own criterion: PHPStan's rules and its phpstan/* extensions' live in its namespace.
            if (str_starts_with($rule, 'PHPStan\\')) {
                continue;
            }
            $translations[] = Translation::missing($rule, \sprintf('mago-phpstan-bridge leaves it out: %s.', $reason));
        }

        // Always there: PHPStan's CLI adds the level's rules, and some of PHPStan's run at any level.
        $translations[] = Translation::missing(
            null === $listing->level ? 'PHPStan\'s own rules' : \sprintf('PHPStan\'s own rules (level %s)', $listing->level),
            'The rules of PHPStan\'s levels and of its phpstan/* extensions need its full analyser. `mago analyze` has its own checks, under its own codes: compare them by hand.',
        );

        $host = ['command' => ['php', $worker], 'environment' => [self::CONFIG_VARIABLE => $config]];
        if (null !== $workingDirectory) {
            $host['workingDirectory'] = $workingDirectory;
        }

        return new Migration(
            'PHPStan configuration '.basename($config),
            $translations,
            paths: [] !== $paths ? $paths : array_map(static fn (string $path): string => self::relative($path, $workspace), $listing->paths),
            includes: $includes,
            extensionHosts: [self::EXTENSION_HOST => $host],
        );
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
