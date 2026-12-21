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

        $migration = $this->recorder()->record($migration, $directory.'/phparkitect.php', $directory, $this->baseline);

        self::assertSame([], $migration->unsupported);
        self::assertSame(basename($this->baseline), basename((string) $migration->guardBaseline));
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
            $migration = $this->recorder()->record($migration, $directory.'/phparkitect.php', $workspace, $this->baseline);

            self::assertNull($migration->guardBaseline);
            self::assertFileDoesNotExist($this->baseline);
        } finally {
            exec('rm -rf '.escapeshellarg($directory));
        }
    }

    public function testAConfigurationWithoutBaselineIsLeftAsItIs(): void
    {
        $config = (string) realpath(__DIR__.'/../Fixtures/phparkitect/phparkitect.php');
        $migration = (new ArkitectMigrator())->migrate($config);

        self::assertSame($migration, $this->recorder()->record($migration, $config, \dirname($config), $this->baseline));
        self::assertFileDoesNotExist($this->baseline);
    }

    private function recorder(): ArkitectBaseline
    {
        return new ArkitectBaseline(new MagoRunner((string) realpath(__DIR__.'/../../vendor/bin/mago')));
    }
}
