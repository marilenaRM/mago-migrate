<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\PhpInsights;

use MagoMigrate\Extension\PhpInsightsExtension;
use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\PhpInsightsParityChecker;
use MagoMigrate\Parity\PhpInsightsRunner;
use MagoMigrate\PhpInsights\Config;
use MagoMigrate\PhpInsights\ConfigReader;
use MagoMigrate\PhpInsights\Insight;
use MagoMigrate\PhpInsights\PhpInsightsMigrator;
use MagoMigrate\Report\MarkdownReport;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * PHP Insights cannot be installed with mago-migrate's own PHP_CodeSniffer: it is in tests/tools.
 */
final class PhpInsightsTest extends TestCase
{
    private const string ROOT = __DIR__.'/../..';
    private const string PROJECT = self::ROOT.'/tests/Fixtures/phpinsights/project';
    private const string PHP_INSIGHTS = self::ROOT.'/tests/tools/phpinsights/vendor/bin/phpinsights';

    protected function setUp(): void
    {
        if (!is_file(self::PHP_INSIGHTS)) {
            self::markTestSkipped('Run `composer install --working-dir=tests/tools/phpinsights`.');
        }
    }

    public function testTheConfigurationIsReadByPhpInsights(): void
    {
        $config = $this->config();
        $insights = array_column($config->insights, null, 'name');

        self::assertSame('default', $config->preset);
        self::assertSame(['min-quality' => 90], $config->requirements);
        self::assertSame(['Closed.php', 'Old.php', 'Service.php', 'Shared.php', 'functions.php'], array_map(basename(...), $config->files));
        self::assertArrayNotHasKey('Generic.Files.LineLength', $insights);
        // From the preset, over the sniff's own.
        self::assertSame(1, $insights['SlevomatCodingStandard.TypeHints.DeclareStrictTypes']->sniff?->int('linesCountBeforeDeclare'));
        self::assertSame(['src/Legacy'], $insights['Squiz.PHP.Eval']->excludes);
        // Deprecated: the fixers it became count.
        self::assertArrayHasKey('braces_position', $insights['braces']->fixers);
        self::assertSame(['modifier_keywords' => ['elements' => ['const', 'method', 'property']]], $insights['visibility_required']->fixers);
    }

    public function testMigration(): void
    {
        $migration = $this->migration();
        $translations = array_column($migration->translations, null, 'sourceRule');

        self::assertSame(['App\Insights\NoInsight'], $migration->unsupported);
        self::assertSame(['src'], $migration->paths);
        self::assertContains('src/**/*Generated*', $migration->excludes);
        self::assertStringContainsString('`min-quality` 90', $migration->differences[0]);

        $rules = $migration->lintRules();
        self::assertSame(['threshold' => 5, 'method-threshold' => 3], $rules['cyclomatic-complexity']);
        self::assertSame(['**/*src/Legacy*'], $rules['no-eval']['exclude']);
        // Two checks share the rule.
        self::assertSame(['dump', 'define'], $rules['disallowed-functions']['functions']);

        self::assertSame(Status::Equivalent, $translations['ForbiddenNormalClasses']->status);
        // The extension's rules run on every file.
        self::assertSame(Status::Approximate, $translations['ForbiddenTraits']->status);
        self::assertStringContainsString('keeps it from `src/Legacy`', implode(' ', $translations['ForbiddenTraits']->notes));
        self::assertStringContainsString('composer audit', implode(' ', $translations['ForbiddenSecurityIssues']->notes));
        self::assertStringContainsString('setLocale', $migration->extensionHosts['phpinsights']['environment'][PhpInsightsExtension::RULES_VARIABLE]);
    }

    #[TestWith(['default'])]
    #[TestWith(['symfony'])]
    public function testEveryInsightOfAPresetHasAStatus(string $preset): void
    {
        $file = sys_get_temp_dir().'/mago-migrate-phpinsights-'.bin2hex(random_bytes(6)).'.php';
        file_put_contents($file, "<?php\n\nreturn ['preset' => '".$preset."'];\n");

        try {
            $config = (new ConfigReader(self::PHP_INSIGHTS))->read($file, self::PROJECT, ['src']);
        } finally {
            unlink($file);
        }
        $migration = (new PhpInsightsMigrator())->migrate($config, $preset, self::PROJECT);

        self::assertGreaterThan(190, \count($config->insights));
        self::assertSame([], $migration->unsupported);
        self::assertSame(
            array_map(static fn (Insight $insight): string => $insight->name, $config->insights),
            array_map(static fn (Translation $translation): string => $translation->sourceRule, $migration->translations),
        );
    }

    /**
     * Mago matches globs against absolute paths too, and the Symfony preset excludes `var`.
     */
    public function testTheProjectMayBeUnderAnExcludedName(): void
    {
        $base = sys_get_temp_dir().'/mago-migrate-'.bin2hex(random_bytes(6));
        $workspace = $base.'/var/tests';
        mkdir($workspace.'/var', 0o777, true);
        file_put_contents($workspace.'/A.php', "<?php\n\neval(\$a);\n");
        file_put_contents($workspace.'/var/B.php', "<?php\n\neval(\$a);\n");
        $config = new Config('symfony', [new Insight('Squiz.PHP.Eval', 'EvalSniff', sniff: new \MagoMigrate\Phpcs\Sniff('Squiz.PHP.Eval'))], [realpath($workspace) ?: $workspace], ['var']);

        try {
            file_put_contents($workspace.'/mago.toml', (new ConfigWriter())->write((new PhpInsightsMigrator())->migrate($config, 'x', $workspace)));
            $issues = (new MagoRunner(self::ROOT.'/vendor/bin/mago'))->lintIssues($workspace.'/mago.toml', $workspace, ['no-eval']);
        } finally {
            array_map(unlink(...), [$workspace.'/A.php', $workspace.'/var/B.php', $workspace.'/mago.toml']);
            array_map(rmdir(...), [$workspace.'/var', $workspace, $base.'/var', $base]);
        }

        self::assertSame(['A.php'], array_map(static fn ($issue): string => basename($issue->file), $issues));
    }

    public function testParity(): void
    {
        $migration = $this->migration();
        $checker = new PhpInsightsParityChecker(new PhpInsightsRunner(self::PHP_INSIGHTS), self::ROOT.'/vendor/bin/mago');
        $parity = $checker->check($migration, $this->config(), self::PROJECT.'/phpinsights.php', self::PROJECT);

        self::assertSame(5, $parity->files);
        $counts = [];
        foreach ($parity->comparisons as $comparison) {
            $counts[$comparison->sourceRules[0] ?? $comparison->magoCodes[0]] = $this->counts($comparison);
        }
        self::assertSame([
            'ForbiddenDefineFunctions' => [2, 0, 0],
            'ForbiddenFinalClasses' => [1, 0, 0],
            'ForbiddenGlobals' => [1, 0, 0],
            'ForbiddenNormalClasses' => [1, 0, 0],
            // setLocale() is allowed.
            'ForbiddenSetterSniff' => [1, 0, 0],
            'ForbiddenTraits' => [1, 0, 0],
            'Generic.PHP.ForbiddenFunctions' => [1, 0, 0],
            'MethodCyclomaticComplexityIsHigh' => [1, 0, 0],
            // Legacy/ is excluded for this one.
            'Squiz.PHP.Eval' => [1, 0, 0],
            'Squiz.PHP.GlobalKeyword' => [1, 0, 0],
            // And for ForbiddenTraits, which the extension cannot leave out.
            'phpinsights-trait' => [0, 0, 1],
        ], $counts);
        self::assertSame([1, []], $parity->formatted['no_singleline_whitespace_before_semicolons']);

        $report = (new MarkdownReport())->render($migration, source: $parity);
        self::assertStringContainsString('as `phpinsights fix` did', $report);
        self::assertStringContainsString('| no_singleline_whitespace_before_semicolons | equivalent | 1 | 0 |', $report);
    }

    private function config(): Config
    {
        return (new ConfigReader(self::PHP_INSIGHTS))->read(self::PROJECT.'/phpinsights.php', (string) realpath(self::PROJECT), ['src']);
    }

    private function migration(): Migration
    {
        return (new PhpInsightsMigrator())->migrate($this->config(), 'phpinsights.php', self::PROJECT, extension: (string) realpath(self::ROOT.'/bin/phpinsights-extension'));
    }

    /**
     * @return array{int, int, int}
     */
    private function counts(Comparison $comparison): array
    {
        return [\count($comparison->matched), \count($comparison->sourceOnly), \count($comparison->magoOnly)];
    }
}
