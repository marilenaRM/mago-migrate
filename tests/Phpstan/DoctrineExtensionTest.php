<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Extension\Doctrine\Settings;
use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\PhpstanLevelParityChecker;
use MagoMigrate\Parity\PhpstanRunner;
use MagoMigrate\Phpstan\BridgeListing;
use MagoMigrate\Phpstan\Parameters;
use MagoMigrate\Phpstan\PhpstanMigrator;
use PHPUnit\Framework\TestCase;

final class DoctrineExtensionTest extends TestCase
{
    private const string WORKER = 'vendor/marilena/mago-migrate/bin/doctrine-extension';

    public function testReadsPhpstanDoctrinesParameters(): void
    {
        self::assertNull(Parameters::fromArray(['level' => 6])->doctrine);
        self::assertEquals(new Settings(), Parameters::fromArray(['level' => 6, 'doctrine' => ['objectManagerLoader' => null]])->doctrine);
        self::assertEquals(
            new Settings('/project/loader.php', true, true, 'App\OrmRepository', true),
            Parameters::fromArray(['level' => 6, 'featureToggles' => ['bleedingEdge' => true], 'doctrine' => ['objectManagerLoader' => '/project/loader.php', 'reportUnknownTypes' => true, 'allowNullablePropertyForRequiredField' => true, 'repositoryClass' => 'App\Repository', 'ormRepositoryClass' => 'App\OrmRepository']])->doctrine,
        );
    }

    public function testRunsTheExtensionWithThoseParameters(): void
    {
        $migration = $this->migrate(new Parameters(6, doctrine: new Settings('/project/tests/loader.php', allowNullablePropertyForRequiredField: true)), self::WORKER);

        self::assertSame([
            'EntityNotFinalRule' => Status::Equivalent,
            'EntityConstructorNotFinalRule' => Status::Equivalent,
            'EntityMappingExceptionRule' => Status::Equivalent,
            'RepositoryMethodCallRule' => Status::Equivalent,
            'EntityColumnRule' => Status::Approximate,
            'EntityRelationRule' => Status::Approximate,
            'DqlRule' => Status::Equivalent,
            'QueryBuilderDqlRule' => Status::Missing,
        ], $this->rules($migration));
        self::assertStringNotContainsString('phpstan-doctrine', implode(' ', $migration->unsupported));
        $settings = $migration->extensionHosts['doctrine']['environment']['MAGO_MIGRATE_DOCTRINE'];
        self::assertSame('{"objectManagerLoader":"tests/loader.php","allowNullablePropertyForRequiredField":true}', $settings);
        self::assertEquals(new Settings('tests/loader.php', allowNullablePropertyForRequiredField: true), Settings::decode($settings));
        self::assertStringContainsString("[extension-hosts.doctrine]\ncommand = [\"php\", \"".self::WORKER."\"]\n", (new ConfigWriter())->write($migration));
    }

    public function testTellsWhichRulesCheckNothingWithoutAnObjectManager(): void
    {
        $silent = [];
        foreach ($this->migrate(new Parameters(6, doctrine: new Settings()), self::WORKER)->translations as $translation) {
            if (str_contains($translation->notes[0] ?? '', 'without `doctrine.objectManagerLoader`')) {
                $silent[] = $translation->sourceRule;
            }
        }

        self::assertSame(['PHPStan\Rules\Doctrine\ORM\EntityMappingExceptionRule', 'PHPStan\Rules\Doctrine\ORM\DqlRule'], $silent);
    }

    public function testLeavesAProjectWithoutPhpstanDoctrineAlone(): void
    {
        $migration = $this->migrate(new Parameters(6), self::WORKER);

        self::assertSame([], $migration->extensionHosts);
        self::assertSame([], $this->rules($migration));
    }

    /** The configuration may include extension.neon, for the types, without rules.neon. */
    public function testIgnoresWhatPhpstanDoesNotReport(): void
    {
        $listing = new BridgeListing([], 1, [], ['PHPStan\Rules\Doctrine\ORM\EntityColumnRule' => 'a rule of PHPStan or one of its own extensions']);
        $migration = $this->migrate(new Parameters(1, doctrine: new Settings()), self::WORKER, $listing);

        self::assertSame(['EntityColumnRule' => Status::Approximate], $this->rules($migration));
        self::assertSame([
            'doctrine/final-entity',
            'doctrine/final-constructor',
            'doctrine/invalid-mapping',
            'doctrine/unknown-field',
            'doctrine/association-type',
            'doctrine/invalid-dql',
            'doctrine/undefined-repository-method',
        ], $migration->analyzerIgnore);
    }

    public function testTranslatesIgnoreErrorsByIdentifier(): void
    {
        $parameters = new Parameters(null, ignoreErrors: [['identifier' => 'doctrine.associationType', 'path' => '/project/src/Legacy.php']], doctrine: new Settings());

        self::assertContains(['code' => 'doctrine/association-type', 'in' => ['src/Legacy.php']], $this->migrate($parameters, self::WORKER)->analyzerIgnore);
    }

    /** Runs both tools, with the project's object manager: only the differences the notes tell remain. */
    public function testTheFixturesShowWhatTheNotesSay(): void
    {
        self::assertSame([
            // A nullable collection; an ArrayCollection is Mago's alone.
            'doctrine.associationType' => ['Supplier.php:54'],
            // An integer for a float.
            'doctrine.columnType' => ['Supplier.php:33'],
            // The query builder's.
            'doctrine.dql' => ['Queries.php:43'],
            'doctrine/association-type' => ['Supplier.php:57'],
            // PHPStan's own rule, which Mago has no counterpart for.
            'property.onlyRead' => ['Order.php:27', 'Order.php:49', 'Order.php:72', 'Order.php:76'],
        ], $this->differences('phpstan.neon', matched: 42));
    }

    /** From the attributes alone, the mapping's errors and the DQL are out of reach, of PHPStan as of Mago. */
    public function testReadsTheAttributesWithoutAnObjectManager(): void
    {
        self::assertSame([
            'doctrine.associationType' => ['Supplier.php:54'],
            'doctrine.columnType' => ['Supplier.php:33'],
            'doctrine/association-type' => ['Supplier.php:57'],
            'property.onlyRead' => ['Order.php:27', 'Order.php:49', 'Order.php:72', 'Order.php:76'],
        ], $this->differences('attributes.neon', matched: null));
    }

    /**
     * @return array<string, list<string>> what one tool alone reports, by PHPStan identifier or Mago code
     */
    private function differences(string $file, ?int $matched): array
    {
        $root = \dirname(__DIR__, 2);
        $workspace = $root.'/tests/Fixtures/phpstan-doctrine';
        $config = $workspace.'/'.$file;
        $phpstan = $root.'/vendor/bin/phpstan';
        $mago = new MagoRunner($root.'/vendor/bin/mago');
        $parameters = Parameters::read($phpstan, $config, $workspace);

        $migration = (new PhpstanMigrator())->migrate($parameters, null, $workspace, null, $config, includes: [$root.'/vendor/doctrine', $root.'/vendor/psr'], workingDirectory: $workspace, magoCodes: $mago->analyzerCodes(), counterparts: ['doctrine' => $root.'/bin/doctrine-extension']);
        $comparisons = (new PhpstanLevelParityChecker(new PhpstanRunner($phpstan), $mago))->check($migration, $parameters, $config, $workspace);

        $differences = [];
        $count = 0;
        foreach ($comparisons as $comparison) {
            $count += \count($comparison->matched);
            $findings = [...$comparison->sourceOnly, ...$comparison->magoOnly];
            if ([] !== $findings) {
                $differences[$comparison->sourceRules[0] ?? $comparison->magoCodes[0]] = array_map(static fn (Finding $finding): string => basename($finding->file).':'.$finding->line, $findings);
            }
        }
        ksort($differences);
        if (null !== $matched) {
            self::assertSame($matched, $count);
        }

        return $differences;
    }

    private function migrate(Parameters $parameters, ?string $worker, ?BridgeListing $listing = null): Migration
    {
        return (new PhpstanMigrator())->migrate($parameters, $listing, '/project', null, 'phpstan.neon', counterparts: null === $worker ? [] : ['doctrine' => $worker]);
    }

    /**
     * @return array<string, Status>
     */
    private function rules(Migration $migration): array
    {
        $rules = [];
        foreach ($migration->translations as $translation) {
            if (str_starts_with($translation->sourceRule, 'PHPStan\Rules\Doctrine\ORM\\')) {
                $rules[substr($translation->sourceRule, \strlen('PHPStan\Rules\Doctrine\ORM\\'))] = $translation->status;
            }
        }

        return $rules;
    }
}
