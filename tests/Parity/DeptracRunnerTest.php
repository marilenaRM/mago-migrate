<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Parity;

use MagoMigrate\Parity\DeptracRunner;
use MagoMigrate\Parity\Finding;
use PHPUnit\Framework\TestCase;

final class DeptracRunnerTest extends TestCase
{
    public function testReadsViolationsByTheLayerDependedOn(): void
    {
        $json = json_encode(['Report' => [], 'files' => ['/app/src/A.php' => ['messages' => [
            ['message' => 'App\\A must not depend on App\\B (Add on on Infra)', 'line' => 7, 'type' => 'error'],
            ['message' => 'App\\A has uncovered dependency on Psr\\Log', 'line' => 8, 'type' => 'warning'],
        ]]]], \JSON_THROW_ON_ERROR);

        $findings = DeptracRunner::read($json, ['Infra', 'Add on']);

        self::assertSame(['/app/src/A.php:7 Layer Infra App\\B'], array_map(static fn (Finding $finding): string => $finding->location().' '.$finding->check.' '.$finding->message, $findings));
    }

    public function testReadsAReportWithoutViolations(): void
    {
        self::assertSame([], DeptracRunner::read('{"Report": {"Violations": 0}, "files": []}', []));
    }

    public function testRefusesAnErrorItCannotRead(): void
    {
        $this->expectExceptionMessage('Unexpected Deptrac error in a.php: Syntax error');

        DeptracRunner::read('{"files": {"a.php": {"messages": [{"message": "Syntax error", "line": 1, "type": "error"}]}}}', []);
    }
}
