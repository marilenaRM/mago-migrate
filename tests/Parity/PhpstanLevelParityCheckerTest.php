<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Parity;

use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\PhpstanLevelParityChecker;
use MagoMigrate\Parity\PhpstanRunner;
use MagoMigrate\Phpstan\Parameters;
use PHPUnit\Framework\TestCase;

final class PhpstanLevelParityCheckerTest extends TestCase
{
    public function testMatchesThroughTheMappingSameLineFirst(): void
    {
        $checker = new PhpstanLevelParityChecker(new PhpstanRunner('phpstan'), new MagoRunner('mago'));
        $phpstan = [
            new Finding('/a.php', 12, 'argument.type', 'Parameter #1 expects int, string given.'),
            new Finding('/a.php', 10, 'argument.type', 'Parameter #1 expects int, string given.'),
            new Finding('/a.php', 20, 'closure.unusedUse', 'Anonymous function has an unused use $x.'),
        ];
        $mago = [
            // Spans lines 10 to 12: it must go to the error on line 10, the other one has its own issue on line 12.
            new Finding('/a.php', 10, 'invalid-argument', 'Invalid argument type.', 12),
            new Finding('/a.php', 12, 'invalid-argument', 'Invalid argument type.'),
            new Finding('/a.php', 12, 'mixed-argument', 'Too general.'),
        ];

        $comparisons = $checker->compare($phpstan, $mago, new Parameters(5));

        self::assertSame([['argument.type'], ['closure.unusedUse'], []], array_map(static fn ($comparison): array => $comparison->sourceRules, $comparisons));
        self::assertCount(2, $comparisons[0]->matched);
        self::assertSame([], $comparisons[0]->sourceOnly);
        // No Mago code for an identifier Mago lacks.
        self::assertSame([], $comparisons[1]->magoCodes);
        self::assertCount(1, $comparisons[1]->sourceOnly);
        // mixed-argument is not a level-5 code of argument.type.
        self::assertSame(['mixed-argument'], $comparisons[2]->magoCodes);
        self::assertCount(1, $comparisons[2]->magoOnly);
    }
}
