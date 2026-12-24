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
use Symfony\Component\Process\Process;

final class DeadCodeExtensionTest extends TestCase
{
    private const string PROJECT = __DIR__.'/../Fixtures/dead-code-project';
    private const string WORKER = 'vendor/marilena/mago-migrate/bin/dead-code-extension';

    public function testReadsTheDetectorsParameters(): void
    {
        self::assertNull(Parameters::fromArray(['level' => 6])->deadCode);
        self::assertEquals(new Settings(), Parameters::fromArray(['level' => 6, 'shipmonkDeadCode' => []])->deadCode);
        self::assertEquals(
            new Settings(['unused-constant', 'never-read-property'], true, true, true, ['/project/tests'], ['symfony' => true, 'vendor' => false], ['/project/var/App.xml'], '/project/config', '/project/app/composer.json'),
            Parameters::fromArray(['level' => 6, 'symfony' => ['containerXmlPath' => '/project/var/App.xml'], 'shipmonkDeadCode' => [
                'trackMixedAccess' => null,
                'reportTransitivelyDeadMethodAsSeparateError' => true,
                'detect' => ['deadMethods' => true, 'deadConstants' => false, 'deadEnumCases' => true, 'deadProperties' => ['neverRead' => false, 'neverWritten' => true]],
                'usageProviders' => ['symfony' => ['enabled' => true, 'configDir' => '/project/config', 'containerXmlPaths' => []], 'twig' => ['enabled' => null], 'vendor' => ['enabled' => false], 'composer' => ['composerJsonPath' => '/project/app/composer.json']],
                'usageExcluders' => ['tests' => ['enabled' => true, 'devPaths' => ['/project/tests']], 'usageOverMixed' => ['enabled' => true]],
            ]])->deadCode,
        );
    }

    public function testRunsTheExtensionWithThoseParameters(): void
    {
        $settings = new Settings(['unused-constant'], testPaths: ['/project/tests'], providers: ['symfony' => true, 'vendor' => true, 'nette' => true], containerXmlPaths: ['/project/var/App.xml'], composerJson: '/project/app/composer.json');
        $migration = $this->migrate(new Parameters(6, ['/project/src'], ['/project/src/Kernel.php'], deadCode: $settings), self::WORKER);

        self::assertSame([
            'shipmonk.deadMethod' => Status::Approximate,
            'shipmonk.deadEnumCase' => Status::Approximate,
            'shipmonk.deadProperty.neverRead' => Status::Approximate,
            'shipmonk.deadProperty.neverWritten' => Status::Approximate,
        ], $this->rules($migration));
        self::assertEquals(
            new Settings(['unused-constant'], testPaths: ['tests'], providers: ['symfony' => true], containerXmlPaths: ['var/App.xml'], composerJson: 'app/composer.json', paths: ['src'], includes: ['src/Kernel.php']),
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
        ], $this->differences('phpstan.neon', 34));
    }

    /** Neither what the tests call, nor what is called on `mixed`; dead members are grouped. */
    public function testLeavesOutTheTestsAndMixed(): void
    {
        self::assertSame([
            'shipmonk.deadEnumCase' => ['Configured.php:61'],
            'shipmonk.deadProperty.neverRead' => ['Cart.php:77'],
        ], $this->differences('tests-excluded.neon', 38));
    }

    /** What the other files use is not known then. */
    public function testReportsNothingOnAPartOfTheProject(): void
    {
        $settings = ['paths' => ['src']];

        self::assertContains('src/Shape.php Shop\Shape::area', $this->report($settings));
        self::assertSame([], $this->report($settings, ['src/Shape.php']));
        self::assertSame([], $this->report(['paths' => [(string) realpath(self::PROJECT)]], ['src/Shape.php']));
        // A file the mago.toml only includes is not a missing one.
        self::assertContains('src/Shape.php Shop\Shape::area', $this->report(['paths' => ['src'], 'includes' => ['src/Legacy.php']], paths: ['src/Shape.php', 'src/Scripts.php'], includes: ['src/Legacy.php']));
    }

    public function testReadsTheScriptsOfTheComposerJsonGiven(): void
    {
        self::assertContains('src/Scripts.php Shop\Scripts::install', $this->report([]));
        self::assertNotContains('src/Scripts.php Shop\Scripts::install', $this->report(['composerJson' => 'app/composer.json']));
    }

    /** Any package of Symfony turns its uses on, as in the detector: a console application has no http-kernel. */
    public function testKnowsSymfonyByAnyOfItsPackages(): void
    {
        $symfony = \dirname(__DIR__, 2).'/vendor/symfony/event-dispatcher-contracts';

        self::assertContains('src/Scripts.php Shop\Scripts::onKernelRequest', $this->report([]));
        self::assertNotContains('src/Scripts.php Shop\Scripts::onKernelRequest', $this->report([], includes: [$symfony]));
    }

    /**
     * @param array<string, mixed> $settings
     * @param list<string>         $files    to analyse alone, of the project's paths
     * @param list<string>         $includes
     * @param list<string>         $paths
     *
     * @return list<string> the file and the name of each dead member
     */
    private function report(array $settings, array $files = [], array $includes = [], array $paths = ['src']): array
    {
        $root = \dirname(__DIR__, 2);
        $config = (string) tempnam(sys_get_temp_dir(), 'dead-code').'.toml';
        $toml = static fn (array $strings): string => (string) json_encode($strings, \JSON_UNESCAPED_SLASHES);
        file_put_contents($config, \sprintf(
            "[source]\npaths = %s\nincludes = %s\n[extension-hosts.dead-code]\ncommand = %s\nworking-directory = %s\nenvironment = { MAGO_MIGRATE_DEAD_CODE = '%s' }\n",
            $toml($paths),
            $toml($includes),
            $toml(['php', $root.'/bin/dead-code-extension']),
            json_encode(self::PROJECT, \JSON_UNESCAPED_SLASHES),
            json_encode((object) $settings, \JSON_UNESCAPED_SLASHES),
        ));
        try {
            $process = new Process([$root.'/vendor/bin/mago', '--no-version-check', '--workspace', self::PROJECT, '--config', $config, 'analyze', '--reporting-format', 'short', ...$files], self::PROJECT);
            $process->run();
        } finally {
            unlink($config);
        }
        self::assertStringNotContainsString('ERROR', $process->getErrorOutput());
        preg_match_all('~^(\S+?):\d+:\d+: error\[dead-code/unused-method\]: Method `(.+?)\(\)`~m', $process->getOutput(), $matches, \PREG_SET_ORDER);

        return array_map(static fn (array $match): string => $match[1].' '.$match[2], $matches);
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
