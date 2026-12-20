<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Parity;

use MagoMigrate\Parity\PhpmdRunner;
use PHPUnit\Framework\TestCase;

final class PhpmdRunnerTest extends TestCase
{
    public function testNamesTheFilesPhpmdCouldNotProcess(): void
    {
        $report = PhpmdRunner::read((string) json_encode(['files' => [], 'errors' => [
            ['fileName' => '/gone/Named.php', 'message' => 'The keyword "parent" was used as type hint.'],
            // PDepend's parse errors leave the name empty: it ends the message's first line, before the trace.
            ['fileName' => '', 'message' => "Unexpected token: [, line: 107, col: 63, file: /gone/My Lib/legacy.inc.\n#0 Parser.php(8056): trace"],
            ['fileName' => '', 'message' => 'Something without a file.'],
        ]]));

        self::assertSame(['/gone/Named.php', '/gone/My Lib/legacy.inc'], $report->unprocessed);
    }
}
