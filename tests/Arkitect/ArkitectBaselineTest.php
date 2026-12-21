<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Arkitect;

use Arkitect\Rules\Violation;
use MagoMigrate\Arkitect\ArkitectBaseline;
use MagoMigrate\Arkitect\ArkitectMigrator;
use MagoMigrate\Extension\ArkitectExtension;
use MagoMigrate\Parity\MagoRunner;
use PHPUnit\Framework\TestCase;

final class ArkitectBaselineTest extends TestCase
{
    private const string DIRECTORY = __DIR__.'/../Fixtures/phparkitect/baselined';

    private string $baseline;

    protected function setUp(): void
    {
        $this->baseline = sys_get_temp_dir().'/mago-migrate-arkitect-baseline-'.bin2hex(random_bytes(4)).'.toml';
    }

    protected function tearDown(): void
    {
        @unlink($this->baseline);
    }

    public function testGuardTakesTheEntriesOfItsIssuesAndThePluginTheRest(): void
    {
        $directory = (string) realpath(self::DIRECTORY);
        $migration = (new ArkitectMigrator())->migrate($directory.'/phparkitect.php');
        self::assertSame(['phparkitect-baseline.json: `mago-migrate phparkitect --output=mago.toml` records it in a guard baseline and the plugin'], $migration->unsupported);

        $recorded = $this->recorder()->record($migration, $directory.'/phparkitect.php', $directory, $this->baseline);
        $migration = $recorded->migration;

        self::assertSame([], $migration->unsupported);
        self::assertSame(basename($this->baseline), basename((string) $migration->guardBaseline));
        // The code is outside the configuration's directory; no entry is out of place.
        self::assertSame([\sprintf('The guard baseline names 2 files outside %s by absolute path, as Mago keys them: it matches in this checkout only. Put the mago.toml in a directory holding the code, such as the project root, then migrate again.', $directory)], $recorded->warnings);
        self::assertCount(1, $migration->differences);
        $environment = $migration->extensionHosts[ArkitectMigrator::EXTENSION_HOST]['environment'][ArkitectExtension::VARIABLE];
        // Guard takes Order's parameter typed Db, on line 43, and Pricing's, which breaks two rules.
        self::assertSame([
            'App\Domain\Model\Order:-1',
            'App\Domain\Model\Order:17',
            'App\Domain\Model\Order:45',
            'App\Ui\Controller\HealthCheck:',
            'App\Ui\Controller\OrderController:13',
        ], array_map(static fn (Violation $entry): string => $entry->getFqcn().':'.$entry->getLine(), ArkitectExtension::baseline($environment)));

        $toml = (string) file_get_contents($this->baseline);
        $source = \dirname($directory).'/src/';
        $issues = [];
        preg_match_all('/file = "([^"]+)"\ncode = "([^"]+)"\nmessage = "[^"]+"\ncount = (\d+)/', $toml, $matches, \PREG_SET_ORDER);
        foreach ($matches as [, $file, $code, $count]) {
            $issues[] = str_replace($source, '', $file).' '.$code.' '.$count;
        }
        // The use statements and the static property read of a baselined dependency go with it.
        self::assertSame([
            'Domain/Model/Order.php disallowed-parameter-type 1',
            'Domain/Model/Order.php disallowed-static-property 1',
            'Domain/Model/Order.php disallowed-use 1',
            'Domain/Service/Pricing.php disallowed-parameter-type 1',
            'Domain/Service/Pricing.php disallowed-use 1',
        ], $issues);
    }

    public function testAnIssueSomeOfWhoseViolationsTheBaselineDoesNotHoldStaysReported(): void
    {
        $directory = sys_get_temp_dir().'/mago-migrate-arkitect-'.bin2hex(random_bytes(4));
        mkdir($directory);
        try {
            file_put_contents($directory.'/phparkitect.php', '<?php return require '.var_export((string) realpath(__DIR__.'/../Fixtures/phparkitect/phparkitect.php'), true).';');
            // Pricing's parameter typed Db breaks rules 1 and 2: only rule 2's violation is baselined.
            $entries = json_decode((string) file_get_contents(self::DIRECTORY.'/phparkitect-baseline.json'), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($entries);
            self::assertIsArray($entries['violations']);
            file_put_contents($directory.'/phparkitect-baseline.json', json_encode(['violations' => [$entries['violations'][4]]], \JSON_THROW_ON_ERROR));
            self::assertIsArray($entries['violations'][4]);
            self::assertSame('App\Domain\Service\Pricing', $entries['violations'][4]['fqcn']);

            $workspace = \dirname((string) realpath(self::DIRECTORY));
            $migration = (new ArkitectMigrator())->migrate($directory.'/phparkitect.php', workspace: $workspace);
            $migration = $this->recorder()->record($migration, $directory.'/phparkitect.php', $workspace, $this->baseline)->migration;

            self::assertNull($migration->guardBaseline);
            self::assertFileDoesNotExist($this->baseline);
        } finally {
            exec('rm -rf '.escapeshellarg($directory));
        }
    }

    public function testAnEntryWhoseLineMovedIsReportedNotTaken(): void
    {
        $directory = sys_get_temp_dir().'/mago-migrate-arkitect-'.bin2hex(random_bytes(4));
        mkdir($directory);
        try {
            file_put_contents($directory.'/phparkitect.php', '<?php return require '.var_export((string) realpath(__DIR__.'/../Fixtures/phparkitect/phparkitect.php'), true).';');
            // Pricing's two violations for its parameter typed Db, on line 13, recorded on line 11.
            $entries = json_decode((string) file_get_contents(self::DIRECTORY.'/phparkitect-baseline.json'), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($entries);
            self::assertIsArray($entries['violations']);
            $moved = [];
            foreach ([4, 5] as $index) {
                self::assertIsArray($entries['violations'][$index]);
                self::assertSame(['App\Domain\Service\Pricing', 13], [$entries['violations'][$index]['fqcn'], $entries['violations'][$index]['line']]);
                $moved[] = ['line' => 11] + $entries['violations'][$index];
            }
            file_put_contents($directory.'/phparkitect-baseline.json', json_encode(['violations' => $moved], \JSON_THROW_ON_ERROR));

            $workspace = \dirname((string) realpath(self::DIRECTORY));
            $migration = (new ArkitectMigrator())->migrate($directory.'/phparkitect.php', workspace: $workspace);
            $recorded = $this->recorder()->record($migration, $directory.'/phparkitect.php', $workspace, $this->baseline);
        } finally {
            exec('rm -rf '.escapeshellarg($directory));
        }

        // Guard does not see the plugin's violations: it keeps reporting the issue, and says why.
        self::assertNull($recorded->migration->guardBaseline);
        self::assertFileDoesNotExist($this->baseline);
        $warning = 'phparkitect-baseline.json: guard reports 2 violations matching an entry by class and problem but not by line, which phpArkitect skips when the entry\'s line moved. Run `phparkitect prune-baseline`, which refreshes the lines without adding entries, then migrate again.';
        self::assertSame([$warning], $recorded->warnings);
        self::assertCount(2, $recorded->migration->differences);
        self::assertContains($warning, $recorded->migration->differences);
        self::assertCount(2, ArkitectExtension::baseline($recorded->migration->extensionHosts[ArkitectMigrator::EXTENSION_HOST]['environment'][ArkitectExtension::VARIABLE]));
    }

    public function testAnEntryWithoutLineIsReportedNotTaken(): void
    {
        $directory = sys_get_temp_dir().'/mago-migrate-arkitect-'.bin2hex(random_bytes(4));
        mkdir($directory);
        try {
            file_put_contents($directory.'/phparkitect.php', '<?php return require '.var_export((string) realpath(__DIR__.'/../Fixtures/phparkitect/phparkitect.php'), true).';');
            // One of Pricing's two violations for its parameter typed Db, recorded without a line, as prune-baseline keeps a baseline that has none.
            $entries = json_decode((string) file_get_contents(self::DIRECTORY.'/phparkitect-baseline.json'), true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($entries);
            self::assertIsArray($entries['violations']);
            $lineless = [];
            foreach ([5] as $index) {
                self::assertIsArray($entries['violations'][$index]);
                self::assertSame('App\Domain\Service\Pricing', $entries['violations'][$index]['fqcn']);
                $lineless[] = ['line' => null] + $entries['violations'][$index];
            }
            file_put_contents($directory.'/phparkitect-baseline.json', json_encode(['violations' => $lineless], \JSON_THROW_ON_ERROR));

            $workspace = \dirname((string) realpath(self::DIRECTORY));
            $migration = (new ArkitectMigrator())->migrate($directory.'/phparkitect.php', workspace: $workspace);
            $recorded = $this->recorder()->record($migration, $directory.'/phparkitect.php', $workspace, $this->baseline);
        } finally {
            exec('rm -rf '.escapeshellarg($directory));
        }

        self::assertNull($recorded->migration->guardBaseline);
        self::assertSame(['phparkitect-baseline.json: guard reports 1 violation matching an entry without a line, which phpArkitect skips, and guard takes an entry on its own line only. `phparkitect generate-baseline` writes the lines, though it also records the violations reported now; then migrate again.'], $recorded->warnings);
    }

    public function testAConfigurationWithoutBaselineIsLeftAsItIs(): void
    {
        $config = (string) realpath(__DIR__.'/../Fixtures/phparkitect/phparkitect.php');
        $migration = (new ArkitectMigrator())->migrate($config);

        self::assertSame($migration, $this->recorder()->record($migration, $config, \dirname($config), $this->baseline)->migration);
        self::assertFileDoesNotExist($this->baseline);
    }

    private function recorder(): ArkitectBaseline
    {
        return new ArkitectBaseline(new MagoRunner((string) realpath(__DIR__.'/../../vendor/bin/mago')));
    }
}
