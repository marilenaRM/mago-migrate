<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Parity;

use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\Finding;
use PHPUnit\Framework\TestCase;

final class ComparisonTest extends TestCase
{
    public function testMatchesTheSameLineFirst(): void
    {
        $comparison = Comparison::of(['Rule'], ['code'], [new Finding('a.php', 3, 'Rule', '', 9)], [new Finding('a.php', 5, 'code', ''), new Finding('a.php', 3, 'code', '')]);

        self::assertCount(1, $comparison->matched);
        self::assertSame(['a.php:5'], array_map(static fn (Finding $finding) => $finding->location(), $comparison->magoOnly));
    }

    public function testPairsTheSameMessageOnALineBeforeAnyOther(): void
    {
        // Deptrac reports a docblock type Mago does not see on the line of the signature Mago reports.
        $comparison = Comparison::of(
            ['Rule'],
            ['code'],
            [new Finding('a.php', 3, 'Rule', 'Docblock'), new Finding('a.php', 3, 'Rule', 'Parameter')],
            [new Finding('a.php', 3, 'code', 'Parameter')],
        );

        self::assertSame(['Docblock'], array_map(static fn (Finding $finding) => $finding->message, $comparison->sourceOnly));
    }

    public function testPairsOverlappingNodesClosestFirst(): void
    {
        // PHPMD reports a class (1-80) and a method (30-40) on their first lines; Mago on the names, a line further down.
        $comparison = Comparison::of(
            ['Class', 'Method'],
            ['code'],
            [new Finding('a.php', 1, 'Class', '', 80), new Finding('a.php', 30, 'Method', '', 40)],
            [new Finding('a.php', 31, 'code', ''), new Finding('a.php', 2, 'code', '')],
        );

        self::assertTrue($comparison->isIdentical());
    }

    public function testDoesNotMatchAcrossFiles(): void
    {
        $comparison = Comparison::of(['Rule'], ['code'], [new Finding('a.php', 1, 'Rule', '', 10)], [new Finding('b.php', 2, 'code', '')]);

        self::assertCount(1, $comparison->sourceOnly);
        self::assertCount(1, $comparison->magoOnly);
    }

    public function testMatchesALineZeroFindingByFileAndMessage(): void
    {
        $comparison = Comparison::of(
            ['Rule'],
            ['code'],
            [new Finding('a.php', 0, 'Rule', "class '\\App\\Foo'"), new Finding('a.php', 0, 'Rule', 'other')],
            [new Finding('a.php', 7, 'code', "class 'App\\Foo'")],
        );

        self::assertCount(1, $comparison->matched);
        self::assertSame('other', $comparison->sourceOnly[0]->message);
        self::assertSame([], $comparison->magoOnly);
    }
}
