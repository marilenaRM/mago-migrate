<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Parity;

use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\PhpcsParityChecker;
use MagoMigrate\Parity\PhpcsRunner;
use MagoMigrate\Phpcs\PhpcsMigrator;
use MagoMigrate\Phpcs\RulesetReader;
use MagoMigrate\Report\MarkdownReport;
use PHPUnit\Framework\TestCase;

final class PhpcsParityCheckerTest extends TestCase
{
    public function testLintRulesMatchLineByLineAndTheFormatterLeavesNothing(): void
    {
        $workspace = (string) realpath(__DIR__.'/../Fixtures/phpcs/project');
        $vendor = \dirname(__DIR__, 2).'/vendor/bin';
        $migration = (new PhpcsMigrator(new RulesetReader($vendor.'/phpcs')))->migrate($workspace.'/phpcs.xml', workspace: $workspace);

        $parity = (new PhpcsParityChecker(new PhpcsRunner($vendor.'/phpcs'), $vendor.'/mago'))->check($migration, $workspace.'/phpcs.xml', $workspace);

        // Generated/ is excluded for both tools.
        self::assertSame(3, $parity->files);
        self::assertSame(['src/Service.php'], $parity->changedFiles);

        // A sniff crashes on this one: its `eval()`, which only Mago would report, is not compared.
        self::assertSame(['src/Crash.php'], array_keys($parity->aborted));

        $counts = [];
        foreach ($parity->comparisons as $comparison) {
            $counts[$comparison->sourceRules[0] ?? $comparison->magoCodes[0]] = $this->counts($comparison);
        }
        self::assertSame([
            'Generic.PHP.ForbiddenFunctions' => [2, 0, 0],
            'Squiz.Commenting.FunctionComment' => [0, 1, 0],
            'Squiz.PHP.DiscouragedFunctions' => [1, 0, 0],
            // Legacy/ is excluded for this rule.
            'Squiz.PHP.Eval' => [1, 0, 0],
        ], $counts);

        self::assertArrayHasKey('Squiz.ControlStructures.ControlSignature', $parity->formatted);
        foreach ($parity->formatted as $code => [$before, $after]) {
            self::assertGreaterThan(0, $before, $code);
            self::assertSame([], $after, $code);
        }

        $report = (new MarkdownReport())->render($migration, source: $parity);
        self::assertStringContainsString('| Squiz.PHP.Eval | `no-eval` | 1 | 0 | 0 |', $report);
        self::assertMatchesRegularExpression('/\| Squiz\.ControlStructures\.ControlSignature \| equivalent \| \d+ \| 0 \|/', $report);
        self::assertStringContainsString('1 files left out of both tables: PHP_CodeSniffer stopped on an error: ', $report);
        self::assertStringContainsString('as `phpcbf` did', $report);
        self::assertStringNotContainsString('PHP-CS-Fixer', $report);
    }

    /**
     * @return array{int, int, int}
     */
    private function counts(Comparison $comparison): array
    {
        return [\count($comparison->matched), \count($comparison->sourceOnly), \count($comparison->magoOnly)];
    }
}
