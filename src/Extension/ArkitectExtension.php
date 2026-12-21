<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Arkitect\Rules\Violation;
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

    /**
     * The environment with the phpArkitect baseline entries the plugin skips: those `mago guard`'s
     * baseline does not hold. They are copied, so that the phparkitect-baseline.json may change or go.
     *
     * @param list<Violation> $entries
     */
    public static function withBaseline(string $value, array $entries): string
    {
        /** @var array<string, mixed> $settings */
        $settings = json_decode($value, true, flags: \JSON_THROW_ON_ERROR);
        $settings['guarded'] = (object) $settings['guarded'];
        $settings['baseline'] = $entries;

        return json_encode($settings, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return list<Violation> the baseline entries the plugin skips
     */
    public static function baseline(string $value): array
    {
        /** @var array{baseline?: list<array{fqcn: string, error: string, line: int|null, filePath?: string|null}>} $settings */
        $settings = json_decode($value, true, flags: \JSON_THROW_ON_ERROR);

        return array_map(Violation::fromJson(...), $settings['baseline'] ?? []);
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

        return new Extension(self::IDENTIFIER, 'phpArkitect rules for Mago', '0.1.0', analyzerPlugins: [new ArkitectRules($config, getcwd() ?: '.', $guarded, self::baseline($value))]);
    }
}
