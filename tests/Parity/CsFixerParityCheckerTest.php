<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Parity;

use MagoMigrate\CsFixer\CsFixerMigrator;
use MagoMigrate\Parity\CsFixerParityChecker;
use PHPUnit\Framework\TestCase;

final class CsFixerParityCheckerTest extends TestCase
{
    public function testPhpCsFixerHasNothingLeftAfterMagoAndMagoKeepsTheProjectPhpVersion(): void
    {
        $workspace = (string) realpath(__DIR__.'/../Fixtures/php-cs-fixer');
        $config = $workspace.'/.php-cs-fixer.dist.php';
        $vendor = \dirname(__DIR__, 2).'/vendor/bin';
        $migration = (new CsFixerMigrator())->migrate($config, ['src'], [], $workspace.'/composer.json');

        $parity = (new CsFixerParityChecker($vendor.'/php-cs-fixer', $vendor.'/mago'))->check($migration, $config, $workspace, ['src']);

        self::assertSame(1, $parity->files);
        self::assertSame([], $parity->before);
        self::assertSame([], $parity->remaining());
        // Mago only drops the parentheses around the returned value, which no fixer asks for. It keeps
        // the promoted constructor parameters broken, and `(new ArrayObject())->` as PHP 8.2 needs it.
        self::assertSame(['src/Greeter.php'], $parity->changedFiles);
        self::assertSame([1, 1], [$parity->addedLines, $parity->removedLines]);
    }
}
