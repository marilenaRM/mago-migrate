<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\CsFixer;

use MagoMigrate\Mapping\Status;
use PhpCsFixer\Fixer\DeprecatedFixerInterface;
use PhpCsFixer\Fixer\FixerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every Equivalent claim of the mapping, checked on PHP-CS-Fixer's own code samples: Mago
 * must reach the fixer's code, and leave the fixer nothing to change.
 */
final class SampleParityTest extends TestCase
{
    private static ?SampleChecker $checker = null;

    /**
     * @return iterable<string, array{FixerInterface}>
     */
    public static function fixers(): iterable
    {
        foreach (SampleChecker::fixers() as $name => $fixer) {
            if (!$fixer instanceof DeprecatedFixerInterface) {
                yield $name => [$fixer];
            }
        }
    }

    #[DataProvider('fixers')]
    public function testMagoDoesWhatTheFixerDoesWhereTheMappingSaysEquivalent(FixerInterface $fixer): void
    {
        $results = (self::$checker ??= new SampleChecker())->check($fixer);

        if ([] !== array_filter(array_column($results, 'forkOnly')) && \in_array(getenv('MAGO_MIGRATE_MAGO'), [false, ''], true)) {
            self::markTestSkipped('Needs a Mago built from the fork: set MAGO_MIGRATE_MAGO to its binary.');
        }

        $failures = [];
        foreach ($results as $result) {
            if (Status::Equivalent === $result['status'] && !$result['ok']) {
                $failures[] = \sprintf("Sample #%d %s\n--- Mago:\n%s\n--- Mago on the fixer's code:\n%s\n--- the fixer on Mago's code:\n%s", $result['sample'], json_encode($result['configuration']), $result['mago'], $result['magoAfterFixer'], $result['fixer']);
            }
        }

        self::assertSame([], $failures, implode("\n\n", $failures));

        // Where Mago only reports what the fixer fixes, it must report every sample the fixer changes.
        $unreported = array_filter($results, static fn (array $result): bool => $result['onlyReported'] && !$result['reported']);
        self::assertSame([], array_column($unreported, 'sample'), 'Mago does not report these samples.');
        // A fixer the mapping does not translate, or whose samples need no change, has nothing to check.
        $this->addToAssertionCount(1);
    }
}
