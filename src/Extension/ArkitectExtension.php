<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Extension;
use MagoMigrate\Arkitect\ConfigLoader;
use MagoMigrate\Extension\Arkitect\ArkitectRules;

/**
 * The phpArkitect plugin's worker: what it checks comes from the extension host's environment.
 */
final class ArkitectExtension
{
    public const string IDENTIFIER = 'mago-migrate/phparkitect';

    public const string VARIABLE = 'MAGO_MIGRATE_PHPARKITECT';

    /**
     * @param string                $config  the phparkitect.php, absolute or relative to the directory Mago starts the worker in
     * @param array<int, list<int>> $guarded the positions of the shoulds `mago guard` checks, by rule index
     */
    public static function environment(string $config, array $guarded): string
    {
        return json_encode(['config' => $config, 'guarded' => (object) $guarded], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<int, list<int>> the positions of the shoulds `mago guard` checks, by rule index
     */
    public static function guarded(string $value): array
    {
        /** @var array{guarded: array<int|string, list<int>>} $settings */
        $settings = json_decode($value, true, flags: \JSON_THROW_ON_ERROR);
        $guarded = [];
        foreach ($settings['guarded'] as $rule => $positions) {
            $guarded[(int) $rule] = $positions;
        }

        return $guarded;
    }

    public static function fromEnvironment(string $value): Extension
    {
        /** @var array{config: string} $settings */
        $settings = json_decode($value, true, flags: \JSON_THROW_ON_ERROR);
        $guarded = self::guarded($value);
        // phpArkitect's configuration prints nothing, but a warning on stdout would break the protocol.
        ob_start();
        try {
            $config = (new ConfigLoader())->load($settings['config']);
        } finally {
            $output = ob_get_clean();
            if (\is_string($output) && '' !== $output) {
                fwrite(\STDERR, $output);
            }
        }

        return new Extension(self::IDENTIFIER, 'phpArkitect rules for Mago', '0.1.0', analyzerPlugins: [new ArkitectRules($config, $guarded)]);
    }
}
