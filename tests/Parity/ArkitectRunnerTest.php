<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Parity;

use MagoMigrate\Parity\ArkitectRunner;
use PHPUnit\Framework\TestCase;

final class ArkitectRunnerTest extends TestCase
{
    public function testReadsTheJsonReportAfterTheProgress(): void
    {
        $json = "Config file 'phparkitect.php' found\n".json_encode(['totalViolations' => 2, 'details' => [
            'App\Order' => [['error' => 'depends on App\Db, but should not', 'line' => 12], ['error' => 'App\Order should be final']],
        ]]);

        self::assertSame([
            ['class' => 'App\Order', 'error' => 'depends on App\Db, but should not', 'line' => 12],
            ['class' => 'App\Order', 'error' => 'App\Order should be final', 'line' => null],
        ], ArkitectRunner::read((string) $json));
    }

    public function testFailsWithoutAReport(): void
    {
        $this->expectException(\RuntimeException::class);
        ArkitectRunner::read('Fatal error');
    }
}
