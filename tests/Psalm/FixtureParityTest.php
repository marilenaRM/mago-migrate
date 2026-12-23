<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Psalm;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Psalm\ConfigReader;
use MagoMigrate\Psalm\PsalmMigrator;
use PHPUnit\Framework\TestCase;

/**
 * Runs Mago with the migrated configuration of tests/Fixtures/psalm. Psalm is not a dependency: EXPECTED
 * is what Psalm 7.48.2 fails on there, `psalm --no-cache --output-format=json`, `info` left out.
 */
final class FixtureParityTest extends TestCase
{
    private const string WORKSPACE = __DIR__.'/../Fixtures/psalm';

    private const array EXPECTED = [
        'LooseEqualityComparison' => ['packages/mail/Mailer.php:11', 'packages/sms/Sender.php:11', 'src/Domain/Model/Line.php:11', 'src/Domain/Order.php:11', 'src/Legacy/Import.php:11', 'src/Root.php:11', 'tests/OrderCase.php:11'],
        'MissingThrowsDocblock' => ['src/Domain/Thrower.php:11'],
        'PossiblyNullArgument' => ['packages/mail/Mailer.php:15', 'packages/mail/Tests/MailerCase.php:15', 'packages/sms/Sender.php:15', 'packages/sms/Tests/SenderCase.php:15', 'src/Domain/Model/Line.php:15', 'src/Domain/Order.php:15'],
        'UndefinedFunction' => ['src/Legacy/Import.php:12'],
    ];

    private const array CODES = ['identity-comparison' => 'LooseEqualityComparison', 'unhandled-thrown-type' => 'MissingThrowsDocblock', 'possibly-null-argument' => 'PossiblyNullArgument', 'non-existent-function' => 'UndefinedFunction'];

    public function testMagoReportsWhatPsalmFailsOn(): void
    {
        $workspace = (string) realpath(self::WORKSPACE);
        $mago = new MagoRunner(__DIR__.'/../../vendor/bin/mago');
        $migration = (new PsalmMigrator())->migrate((new ConfigReader())->read($workspace.'/psalm.xml'), 'psalm.xml', $workspace, magoCodes: $mago->analyzerCodes());

        $config = tempnam(sys_get_temp_dir(), 'mago-migrate-psalm-').'.toml';
        file_put_contents($config, (new ConfigWriter())->write($migration));
        try {
            // Every analyzer issue: what Psalm does not report must be ignored.
            $findings = [...$mago->analyzeIssues($config, $workspace, null), ...$mago->run($config, $workspace, array_keys($migration->lintRules()), [])];
        } finally {
            unlink($config);
            unlink(substr($config, 0, -5));
        }

        $found = [];
        foreach ($findings as $finding) {
            $file = str_replace($workspace.'/', '', $finding->file);
            $found[self::CODES[$finding->check] ?? $finding->check][] = $file.':'.$finding->line;
        }
        ksort($found);
        $found = array_map(static function (array $places): array {
            sort($places);

            return $places;
        }, $found);

        self::assertSame(self::EXPECTED, $found);
    }

    public function testTheMigrationIsWrittenForTheDirectoryOfTheMagoToml(): void
    {
        $workspace = (string) realpath(self::WORKSPACE);
        $migration = $this->migrate($workspace, \dirname($workspace));

        self::assertSame(['psalm/src', 'psalm/tests', 'psalm/packages'], $migration->paths);
        self::assertSame(['psalm/src/Generated'], $migration->includes);

        $this->expectExceptionMessage('is outside');
        $this->migrate($workspace, $workspace.'/src');
    }

    private function migrate(string $directory, string $workspace): Migration
    {
        return (new PsalmMigrator())->migrate((new ConfigReader())->read($directory.'/psalm.xml'), 'psalm.xml', $workspace);
    }
}
