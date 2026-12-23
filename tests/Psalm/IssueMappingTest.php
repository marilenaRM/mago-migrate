<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Psalm;

use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Psalm\IssueMapping;
use PHPUnit\Framework\TestCase;

final class IssueMappingTest extends TestCase
{
    /** Codes `mago analyze` reports but leaves out of --list-codes, as of 1.67. */
    private const array UNLISTED = [...IssueMapping::COMPILE_ERRORS, 'invalid-param-tag', 'invalid-import-type'];

    private const array LINT_RULES = ['disallowed-functions', 'identity-comparison', 'no-redundant-nullsafe', 'no-shell-execute-string', 'strict-behavior', 'switch-continue-to-break'];

    public function testEveryCodeExists(): void
    {
        $codes = array_filter(array_merge(...array_map(IssueMapping::reportedAs(...), IssueMapping::issues())), static fn (string $code): bool => !\in_array($code, self::LINT_RULES, true));

        self::assertSame([], array_values(array_diff(array_unique($codes), (new MagoRunner(__DIR__.'/../../vendor/bin/mago'))->analyzerCodes(), self::UNLISTED)));
    }

    /** docs/psalm.md tells how the table was measured: what it calls equivalent must be what is written. */
    public function testTheTableIsTheDocumentedOne(): void
    {
        preg_match_all('/^\| `(\w+)` \| equivalent \| `([\w-]+)` \|/m', (string) file_get_contents(__DIR__.'/../../docs/psalm.md'), $rows, \PREG_SET_ORDER);
        self::assertGreaterThan(200, \count($rows));

        foreach ($rows as [, $issue, $code]) {
            self::assertSame($code, IssueMapping::code($issue), $issue);
        }
    }

    public function testAnIssueIsListedOnce(): void
    {
        self::assertSame(IssueMapping::issues(), array_values(array_unique(IssueMapping::issues())));
    }
}
