<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use Mago\Sdk\Extension;
use MagoMigrate\Extension\DeadCode\Accesses;
use MagoMigrate\Extension\DeadCode\DeadCode;
use MagoMigrate\Extension\DeadCode\ObjectsGiven;
use MagoMigrate\Extension\DeadCode\Settings;
use MagoMigrate\Extension\DeadCode\UntypedAccesses;

/**
 * dead-code-detector in `mago analyze`: the methods, constants, enum cases and properties nothing uses.
 */
final readonly class DeadCodeExtension implements Plugin
{
    public const string IDENTIFIER = 'mago-migrate/dead-code';

    public const string PLUGIN = 'dead-code';

    public const string VARIABLE = 'MAGO_MIGRATE_DEAD_CODE';

    private function __construct(
        private Settings $settings,
    ) {
    }

    public static function fromEnvironment(string $settings): Extension
    {
        return new Extension(self::IDENTIFIER, 'Dead code for Mago', '0.1.0', analyzerPlugins: [new self(Settings::decode($settings))]);
    }

    /** Mago prefixes the issues of an analyzer plugin with its identifier. */
    public static function issueCode(string $code): string
    {
        return self::PLUGIN.'/'.$code;
    }

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(self::PLUGIN, 'Dead code for Mago', 'The methods, constants, enum cases and properties nothing uses.', [], true);
    }

    public function register(PluginRegistry $registry): void
    {
        $providers = $this->settings->providers;
        $kinds = array_keys(array_filter([Accesses::TEMPLATE => $providers['twig'] ?? true, Accesses::FORM => $providers['symfony'] ?? true]));

        $registry->registerNodeAnalysisHook(new UntypedAccesses($this->settings->ignoreMixed));
        $registry->registerMethodCallAnalysisHook(new ObjectsGiven($kinds, $providers['reflection'] ?? true));
        $registry->registerAfterAnalysisHook(new DeadCode($this->settings));
    }
}
