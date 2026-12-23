<?php

declare(strict_types=1);

namespace MagoMigrate\Mago;

final class PhpVersion
{
    /**
     * The lowest version a composer.json's `require.php` allows: Mago would otherwise read, and
     * print, the syntax of the latest PHP, such as `new Foo()->bar()` (8.4).
     */
    public static function lowest(string $composerJson): ?string
    {
        if (!is_file($composerJson)) {
            return null;
        }

        $composer = json_decode((string) file_get_contents($composerJson), true);
        $constraint = \is_array($composer) && \is_array($composer['require'] ?? null) ? ($composer['require']['php'] ?? null) : null;

        if (!\is_string($constraint) || 0 === preg_match_all('/\d+\.\d+/', $constraint, $matches)) {
            return null;
        }
        $versions = $matches[0];
        usort($versions, static fn (string $a, string $b): int => version_compare($a, $b));

        return $versions[0];
    }
}
