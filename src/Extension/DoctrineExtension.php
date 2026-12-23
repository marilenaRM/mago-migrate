<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use Mago\Sdk\Extension;
use MagoMigrate\Extension\Doctrine\DqlCalls;
use MagoMigrate\Extension\Doctrine\EntityClasses;
use MagoMigrate\Extension\Doctrine\MagicFinders;
use MagoMigrate\Extension\Doctrine\MappedProperties;
use MagoMigrate\Extension\Doctrine\Metadata;
use MagoMigrate\Extension\Doctrine\Repositories;
use MagoMigrate\Extension\Doctrine\RepositoryCalls;
use MagoMigrate\Extension\Doctrine\RepositoryTypes;
use MagoMigrate\Extension\Doctrine\Settings;
use MagoMigrate\Extension\Doctrine\UndefinedMethods;

/**
 * Doctrine ORM in `mago analyze`: the types of repositories, and phpstan-doctrine's checks of the
 * mapping, the repository calls and the DQL. The worker loads the project's classes and its Doctrine.
 */
final readonly class DoctrineExtension implements Plugin
{
    public const string IDENTIFIER = 'mago-migrate/doctrine';

    public const string PLUGIN = 'doctrine';

    public const string VARIABLE = 'MAGO_MIGRATE_DOCTRINE';

    private function __construct(
        private Settings $settings,
    ) {
    }

    public static function fromEnvironment(string $settings): Extension
    {
        return new Extension(self::IDENTIFIER, 'Doctrine for Mago', '0.1.0', analyzerPlugins: [new self(Settings::decode($settings))]);
    }

    /** Mago prefixes the issues of an analyzer plugin with its identifier. */
    public static function issueCode(string $code): string
    {
        return self::PLUGIN.'/'.$code;
    }

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(self::PLUGIN, 'Doctrine for Mago', 'Doctrine ORM\'s types, and checks of its mapping, repositories and DQL.', [], true);
    }

    public function register(PluginRegistry $registry): void
    {
        $metadata = new Metadata($this->settings->objectManagerLoader);
        $repositories = new Repositories();
        $finders = new MagicFinders($metadata, $repositories);
        $properties = new MappedProperties($metadata);

        $registry->registerMethodReturnTypeProvider(new RepositoryTypes($metadata, $this->settings->repositoryClass ?? 'Doctrine\ORM\EntityRepository'));
        $registry->registerMethodReturnTypeProvider($finders);
        $registry->enableProviderMemoization();
        $registry->registerPropertyInitializationProvider($properties);
        $registry->registerIssueFilterHook($properties);
        $registry->registerNodeAnalysisHook(new EntityClasses($metadata, $this->settings));
        $registry->registerMethodCallAnalysisHook(new RepositoryCalls($metadata, $repositories, $this->settings->checkOrderByFields));
        $registry->registerMethodCallAnalysisHook(new UndefinedMethods($finders));
        if (null !== $this->settings->objectManagerLoader) {
            $registry->registerMethodCallAnalysisHook(new DqlCalls($metadata));
        }
    }
}
