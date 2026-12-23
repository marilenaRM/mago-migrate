<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\PhpstanLevelParityChecker;
use MagoMigrate\Parity\PhpstanRunner;
use MagoMigrate\Phpstan\BridgeListing;
use MagoMigrate\Phpstan\Parameters;
use MagoMigrate\Phpstan\PhpstanMigrator;
use MagoMigrate\Phpstan\SymfonyExtension;
use PHPUnit\Framework\TestCase;

final class SymfonyExtensionTest extends TestCase
{
    private const string WORKER = 'vendor/'.SymfonyExtension::WORKER;

    public function testRunsMagoSymfonyWithTheContainerPhpstanReads(): void
    {
        $migration = $this->migrate(new Parameters(6, symfony: true, symfonyContainerXmlPath: '/project/var/cache/dev/Container.xml'), self::WORKER);

        self::assertSame(array_fill(0, 6, Status::Approximate), array_column($this->rules($migration), 'status'));
        self::assertStringNotContainsString('phpstan-symfony', implode(' ', $migration->unsupported));
        self::assertStringContainsString(
            "[extension-hosts.symfony]\ncommand = [\"php\", \"-d\", \"xdebug.mode=off\", \"-d\", \"pcov.enabled=0\", \"-d\", \"memory_limit=512M\", \"vendor/friendsofmago/mago-symfony/resources/worker.php\"]\n"
            ."environment = { MAGO_SYMFONY_CONTAINER_XML = \"var/cache/dev/Container.xml\", MAGO_SYMFONY_STRICT_CONTAINER_SERVICES = \"1\" }\n",
            (new ConfigWriter())->write($migration),
        );
    }

    public function testRecommendsMagoSymfonyWhenItIsNotInstalled(): void
    {
        $migration = $this->migrate(new Parameters(6, symfony: true, ignoreErrors: [['identifier' => 'symfonyConsole.optionNotFound']]), null);

        self::assertSame([], $migration->extensionHosts);
        self::assertSame([], array_filter($migration->analyzerIgnore, static fn (string|array $entry): bool => \is_string($entry) && str_starts_with($entry, 'symfony')));
        self::assertCount(6, $this->rules($migration));
        foreach ($this->rules($migration) as $rule) {
            self::assertSame(Status::Missing, $rule->status);
            self::assertStringContainsString('install friendsofmago/mago-symfony', $rule->notes[0]);
        }
    }

    public function testLeavesAProjectWithoutPhpstanSymfonyAlone(): void
    {
        $migration = $this->migrate(new Parameters(6), self::WORKER);

        self::assertSame([], $migration->extensionHosts);
        self::assertSame([], $this->rules($migration));
    }

    /** The configuration may include extension.neon, for the types, without rules.neon. */
    public function testReportsNothingForTheRulesPhpstanDoesNotRun(): void
    {
        $parameters = new Parameters(1, symfony: true, symfonyContainerXmlPath: '/project/container.xml');
        $listing = new BridgeListing([], 1, [], ['PHPStan\Rules\Symfony\UndefinedOptionRule' => 'a rule of PHPStan or one of its own extensions']);
        $migration = $this->migrate($parameters, self::WORKER, $listing);

        self::assertSame(['PHPStan\Rules\Symfony\UndefinedOptionRule'], array_column($this->rules($migration), 'sourceRule'));
        self::assertSame(['MAGO_SYMFONY_CONTAINER_XML' => 'container.xml'], $migration->extensionHosts['symfony']['environment']);
        self::assertSame([
            'symfony/private-service-access',
            'symfony/unknown-console-argument',
            'symfony/invalid-console-input-definition',
            'symfony-tree-builder-root/invalid-root-node-method',
        ], $migration->analyzerIgnore);
    }

    public function testTranslatesIgnoreErrorsByIdentifier(): void
    {
        $parameters = new Parameters(null, ignoreErrors: [['identifier' => 'symfonyContainer.privateService', 'path' => '/project/src/Legacy.php']], symfony: true);

        self::assertContains(['code' => 'symfony/private-service-access', 'in' => ['src/Legacy.php']], $this->migrate($parameters, self::WORKER)->analyzerIgnore);
    }

    public function testListsTheOtherExtensionsAsNotMigrated(): void
    {
        $parameters = Parameters::fromArray(['level' => 6, 'doctrine' => [], 'phpunit' => [], 'strictRulesInstalled' => true]);
        $unsupported = implode("\n", $this->migrate($parameters, null)->unsupported);

        self::assertFalse($parameters->symfony);
        self::assertStringContainsString('`phpstan/phpstan-doctrine`', $unsupported);
        self::assertStringContainsString('`phpstan/phpstan-phpunit`', $unsupported);
        self::assertStringContainsString('`phpstan/phpstan-strict-rules`', $unsupported);
        self::assertStringNotContainsString('deprecation-rules', $unsupported);
    }

    /** Runs both tools: every rule finds something in Mago too, and the differences are the ones its note tells. */
    public function testTheFixturesShowWhatTheNotesSay(): void
    {
        $root = \dirname(__DIR__, 2);
        $workspace = $root.'/tests/Fixtures/phpstan-symfony';
        $config = $workspace.'/phpstan.neon';
        $phpstan = $root.'/vendor/bin/phpstan';
        $mago = new MagoRunner($root.'/vendor/bin/mago');
        $parameters = Parameters::read($phpstan, $config, $workspace);
        self::assertSame($workspace.'/container.xml', $parameters->symfonyContainerXmlPath);

        $migration = (new PhpstanMigrator())->migrate($parameters, null, $workspace, null, $config, includes: [$root.'/vendor/symfony', $root.'/vendor/psr'], workingDirectory: $workspace, magoCodes: $mago->analyzerCodes(), symfonyWorker: $root.'/'.self::WORKER);
        $comparisons = (new PhpstanLevelParityChecker(new PhpstanRunner($phpstan), $mago))->check($migration, $parameters, $config, $workspace);

        $actual = [];
        foreach ($comparisons as $comparison) {
            $actual[$comparison->sourceRules[0] ?? $comparison->magoCodes[0]] = [self::locations($comparison->matched), self::locations($comparison->sourceOnly), self::locations($comparison->magoOnly)];
        }
        ksort($actual);

        self::assertSame([
            // A float default, and an array of integers.
            'argument.type' => [['UnloadedCommand.php:19', 'UnloadedCommand.php:23'], ['UnloadedCommand.php:20', 'UnloadedCommand.php:22', 'UnloadedCommand.php:24'], []],
            // A default on VALUE_NONE.
            'symfony/invalid-console-input-definition' => [[], [], ['UnloadedCommand.php:21']],
            // The command consoleApplicationLoader does not return.
            'symfony/unknown-console-argument' => [[], [], ['UnloadedCommand.php:30']],
            'symfony/unknown-console-option' => [[], [], ['UnloadedCommand.php:32']],
            // Guarded by has().
            'symfony/unknown-service-id' => [[], [], ['Services.php:17']],
            'symfonyConsole.argumentNotFound' => [['LoadedCommand.php:23'], [], []],
            'symfonyConsole.optionNotFound' => [['LoadedCommand.php:25'], [], []],
            // A PSR-11 container.
            'symfonyContainer.privateService' => [['Services.php:14'], ['Services.php:24'], []],
            // NULL_ON_INVALID_REFERENCE, then a PSR-11 container.
            'symfonyContainer.serviceNotFound' => [['Services.php:15'], ['Services.php:19', 'Services.php:25'], []],
        ], $actual);
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    private static function locations(array $findings): array
    {
        return array_map(static fn (Finding $finding): string => basename($finding->file).':'.$finding->line, $findings);
    }

    private function migrate(Parameters $parameters, ?string $worker, ?BridgeListing $listing = null): Migration
    {
        return (new PhpstanMigrator())->migrate($parameters, $listing, '/project', null, 'phpstan.neon', symfonyWorker: $worker);
    }

    /**
     * @return list<Translation>
     */
    private function rules(Migration $migration): array
    {
        return array_values(array_filter($migration->translations, static fn (Translation $translation): bool => str_starts_with($translation->sourceRule, 'PHPStan\Rules\Symfony\\')));
    }
}
