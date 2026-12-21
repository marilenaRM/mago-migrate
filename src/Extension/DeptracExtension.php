<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Extension;
use MagoMigrate\Deptrac\ConfigReader;
use MagoMigrate\Extension\Deptrac\DeptracLayers;

/**
 * The Deptrac layer plugin's worker: what it checks comes from the extension host's environment.
 */
final class DeptracExtension
{
    public const string IDENTIFIER = 'mago-migrate/deptrac';

    public const string VARIABLE = 'MAGO_MIGRATE_DEPTRAC';

    /**
     * @param string       $config       the deptrac.yaml, absolute or relative to the directory Mago starts the worker in
     * @param list<string> $unguarded    classes `mago guard` cannot check as dependers
     * @param list<string> $untranslated layers with no guard restriction
     */
    public static function environment(string $config, array $unguarded, array $untranslated): string
    {
        return json_encode(['config' => $config, 'unguarded' => $unguarded, 'untranslated' => $untranslated], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    public static function fromEnvironment(string $value): Extension
    {
        /** @var array{config: string, unguarded: list<string>, untranslated: list<string>} $settings */
        $settings = json_decode($value, true, flags: \JSON_THROW_ON_ERROR);
        $plugin = new DeptracLayers((new ConfigReader())->read($settings['config']), $settings['unguarded'], $settings['untranslated']);

        return new Extension(self::IDENTIFIER, 'Deptrac layers for Mago', '0.1.0', analyzerPlugins: [$plugin]);
    }
}
