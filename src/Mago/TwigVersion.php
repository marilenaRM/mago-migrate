<?php

declare(strict_types=1);

namespace MagoMigrate\Mago;

/**
 * The oldest Twig 3 version a project runs on, as `[twig.linter] version` takes it: `3.MINOR`.
 */
final class TwigVersion
{
    /** The latest version one of Mago's rules asks for. */
    private const string LATEST = '3.29';

    /**
     * An application runs on the version it locks; its composer.json, when it names Twig at all,
     * is often as wide as `^2.12|^3.0`. A library supports what its composer.json allows.
     */
    public static function lowest(string $directory): ?string
    {
        $composer = self::read($directory.'/composer.json');
        $locked = self::locked($directory);
        if (null !== $locked && 'project' === ($composer['type'] ?? null)) {
            return $locked;
        }

        $constraint = \is_array($composer['require'] ?? null) ? ($composer['require']['twig/twig'] ?? null) : null;
        if (!\is_string($constraint) || 0 === preg_match_all('/\d+(?:\.\d+)*/', $constraint, $matches)) {
            // Twig comes with another package, such as symfony/twig-bundle.
            return $locked;
        }
        $versions = $matches[0];
        usort($versions, static fn (string $a, string $b): int => version_compare($a, $b));

        return self::normalize($versions[0]);
    }

    private static function locked(string $directory): ?string
    {
        $lock = self::read($directory.'/composer.lock');
        foreach (['packages', 'packages-dev'] as $section) {
            $packages = $lock[$section] ?? [];
            foreach (\is_array($packages) ? $packages : [] as $package) {
                if (\is_array($package) && 'twig/twig' === ($package['name'] ?? null) && \is_string($package['version'] ?? null)) {
                    return self::normalize($package['version']);
                }
            }
        }

        return null;
    }

    public static function normalize(string $version): ?string
    {
        if (1 !== preg_match('/^v?(\d+)(?:\.(\d+))?/', $version, $matches)) {
            return null;
        }

        return match ((int) $matches[1]) {
            0, 1, 2 => '3.0',
            3 => '3.'.($matches[2] ?? '0'),
            default => self::LATEST,
        };
    }

    /**
     * @return array<mixed>
     */
    private static function read(string $file): array
    {
        $json = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return \is_array($json) ? $json : [];
    }
}
