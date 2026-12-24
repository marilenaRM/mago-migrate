<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Extension\DeadCode\Settings;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\PhpstanLevelParityChecker;
use MagoMigrate\Parity\PhpstanRunner;
use MagoMigrate\Phpstan\BridgeListing;
use MagoMigrate\Phpstan\DeadCodeExtension;
use MagoMigrate\Phpstan\Parameters;
use MagoMigrate\Phpstan\PhpstanMigrator;
use PHPUnit\Framework\TestCase;

final class DeadCodeExtensionTest extends TestCase
{
    private const string WORKER = 'vendor/marilena/mago-migrate/bin/dead-code-extension';

    public function testReadsTheDetectorsParameters(): void
    {
        self::assertNull(Parameters::fromArray(['level' => 6])->deadCode);
        self::assertEquals(new Settings(), Parameters::fromArray(['level' => 6, 'shipmonkDeadCode' => []])->deadCode);
        self::assertEquals(
            new Settings(['unused-constant', 'never-read-property'], true, true, true, ['/project/tests'], ['symfony' => true, 'vendor' => false], ['/project/var/App.xml'], '/project/config'),
            Parameters::fromArray(['level' => 6, 'symfony' => ['containerXmlPath' => '/project/var/App.xml'], 'shipmonkDeadCode' => [
                'trackMixedAccess' => null,
                'reportTransitivelyDeadMethodAsSeparateError' => true,
                'detect' => ['deadMethods' => true, 'deadConstants' => false, 'deadEnumCases' => true, 'deadProperties' => ['neverRead' => false, 'neverWritten' => true]],
                'usageProviders' => ['symfony' => ['enabled' => true, 'configDir' => '/project/config', 'containerXmlPaths' => []], 'twig' => ['enabled' => null], 'vendor' => ['enabled' => false]],
                'usageExcluders' => ['tests' => ['enabled' => true, 'devPaths' => ['/project/tests']], 'usageOverMixed' => ['enabled' => true]],
            ]])->deadCode,
        );
    }

    public function testRunsTheExtensionWithThoseParameters(): void
    {
        $settings = new Settings(['unused-constant'], testPaths: ['/project/tests'], providers: ['symfony' => true, 'vendor' => true, 'nette' => true], containerXmlPaths: ['/project/var/App.xml']);
        $migration = $this->migrate(new Parameters(6, deadCode: $settings), self::WORKER);

        self::assertSame([
            'shipmonk.deadMethod' => Status::Approximate,
            'shipmonk.deadEnumCase' => Status::Approximate,
            'shipmonk.deadProperty.neverRead' => Status::Approximate,
            'shipmonk.deadProperty.neverWritten' => Status::Approximate,
        ], $this->rules($migration));
        self::assertEquals(
            new Settings(['unused-constant'], testPaths: ['tests'], providers: ['symfony' => true], containerXmlPaths: ['var/App.xml']),
            Settings::decode($migration->extensionHosts['dead-code']['environment']['MAGO_MIGRATE_DEAD_CODE']),
        );
        self::assertStringContainsString('without a counterpart: nette.', implode("\n", $migration->differences));
    }

    public function testRecommendsTheExtensionWhenItIsNotThere(): void
    {
        $migration = $this->migrate(new Parameters(6, deadCode: new Settings()), null);

        self::assertSame([Status::Missing], array_values(array_unique($this->rules($migration), \SORT_REGULAR)));
        self::assertSame([], $migration->extensionHosts);
        self::assertStringContainsString('dead-code-extension', implode("\n", $migration->unsupported));
    }

    /** The bridge lists the detector's rule among those it cannot run. */
    public function testDoesNotAlsoListTheDetectorsRule(): void
    {
        $listing = new BridgeListing([], 1, [], [DeadCodeExtension::RULE => 'needs collected data']);

        self::assertArrayNotHasKey(DeadCodeExtension::RULE, $this->rules($this->migrate(new Parameters(6, deadCode: new Settings()), self::WORKER, $listing)));
    }

    /** Runs both tools: only the differences the notes tell remain. */
    public function testTheFixturesShowWhatTheNotesSay(): void
    {
        self::assertSame([
            // Used in a branch Mago finds impossible.
            'dead-code/unused-constant' => ['Accessed.php:68'],
            // `from('used')`.
            'shipmonk.deadEnumCase' => ['Configured.php:61'],
            // Only appended to.
            'shipmonk.deadProperty.neverRead' => ['Cart.php:77'],
        ], $this->differences('phpstan.neon', 32));
    }

    /** Neither what the tests call, nor what is called on `mixed`; dead members are grouped. */
    public function testLeavesOutTheTestsAndMixed(): void
    {
        self::assertSame([
            'shipmonk.deadEnumCase' => ['Configured.php:61'],
            'shipmonk.deadProperty.neverRead' => ['Cart.php:77'],
        ], $this->differences('tests-excluded.neon', 34));
    }

    /**
     * @return array<string, list<string>> what one tool alone reports, by PHPStan identifier or Mago code
     */
    private function differences(string $file, int $matched): array
    {
        $root = \dirname(__DIR__, 2);
        $workspace = $root.'/tests/Fixtures/phpstan-dead-code';
        $config = $workspace.'/'.$file;
        $phpstan = $root.'/vendor/bin/phpstan';
        $mago = new MagoRunner($root.'/vendor/bin/mago');
        $parameters = Parameters::read($phpstan, $config, $workspace);

        $migration = (new PhpstanMigrator())->migrate($parameters, null, $workspace, null, $config, includes: [$root.'/vendor'], workingDirectory: $workspace, magoCodes: $mago->analyzerCodes(), counterparts: ['dead-code' => $root.'/bin/dead-code-extension']);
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
        self::assertSame($matched, $count);

        return $differences;
    }

    private function migrate(Parameters $parameters, ?string $worker, ?BridgeListing $listing = null): Migration
    {
        return (new PhpstanMigrator())->migrate($parameters, $listing, '/project', null, 'phpstan.neon', counterparts: null === $worker ? [] : ['dead-code' => $worker]);
    }

    /**
     * @return array<string, Status>
     */
    private function rules(Migration $migration): array
    {
        $rules = [];
        foreach ($migration->translations as $translation) {
            if (str_contains(strtolower($translation->sourceRule), 'shipmonk')) {
                $rules[$translation->sourceRule] = $translation->status;
            }
        }

        return $rules;
    }
}
