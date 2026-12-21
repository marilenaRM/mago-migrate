<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\PhpstanParityChecker;
use MagoMigrate\Parity\PhpstanRunner;
use MagoMigrate\Phpstan\BridgeListing;
use MagoMigrate\Phpstan\Parameters;
use MagoMigrate\Phpstan\PhpstanMigrator;
use PHPUnit\Framework\TestCase;

/**
 * The fixture project's own rule, run by PHPStan and by Mago through the bridge: same findings,
 * a trait's once per class using it.
 */
final class BridgeParityTest extends TestCase
{
    public function testTheFixtureRuleReportsTheSameFindingsInMago(): void
    {
        $root = \dirname(__DIR__, 2);
        $worker = $root.'/vendor/marilena/mago-phpstan-bridge/worker.php';
        if (!is_file($worker)) {
            self::markTestSkipped('mago-phpstan-bridge is not installed.');
        }

        $workspace = $root.'/tests/Fixtures/phpstan';
        $config = $workspace.'/phpstan.neon';
        $migration = (new PhpstanMigrator())->migrate(new Parameters(null), BridgeListing::read($worker, $config, $workspace), $workspace, $worker, $config, workingDirectory: $workspace);
        $comparisons = (new PhpstanParityChecker(new PhpstanRunner($root.'/vendor/bin/phpstan'), new MagoRunner($root.'/vendor/bin/mago')))
            ->check($migration, $config, \dirname($worker), $workspace);

        self::assertCount(1, $comparisons);
        self::assertSame(['fixture.noVarDump'], $comparisons[0]->sourceRules);
        self::assertTrue($comparisons[0]->isIdentical());
        $locations = array_map(static fn ($finding): string => basename($finding->location()), $comparisons[0]->matched);
        sort($locations);
        self::assertSame(['Debugging.php:11', 'Debugging.php:11', 'Debugging.php:26', 'Debugging.php:32'], $locations);
    }
}
