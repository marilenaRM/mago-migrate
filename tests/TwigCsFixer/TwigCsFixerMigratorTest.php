<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\TwigCsFixer;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\TwigCsFixerParityChecker;
use MagoMigrate\Parity\TwigCsFixerRunner;
use MagoMigrate\Report\MarkdownReport;
use MagoMigrate\TwigCsFixer\Config;
use MagoMigrate\TwigCsFixer\ConfigReader;
use MagoMigrate\TwigCsFixer\Rule;
use MagoMigrate\TwigCsFixer\TwigCsFixerMigrator;
use PHPUnit\Framework\TestCase;

final class TwigCsFixerMigratorTest extends TestCase
{
    private const string PROJECT = __DIR__.'/../Fixtures/twig-cs-fixer/project';
    private const string VENDOR = __DIR__.'/../../vendor';

    /**
     * @param list<string> $paths
     */
    private function read(array $paths = []): Config
    {
        return (new ConfigReader(self::VENDOR.'/bin/twig-cs-fixer'))->read(self::PROJECT.'/.twig-cs-fixer.dist.php', self::PROJECT, $paths);
    }

    private function migrate(Config $config): Migration
    {
        return (new TwigCsFixerMigrator())->migrate($config, '.twig-cs-fixer.dist.php', self::PROJECT);
    }

    public function testWritesTheTwigSectionsWithWhatTheFinderSelects(): void
    {
        $migration = $this->migrate($this->read());

        self::assertSame(['MagoMigrate\Tests\Fixtures\NoTodoRule'], $migration->unsupported);
        // The Symfony standard has the FileNameRule three times; the two lists of filters are one.
        $rules = array_map(static fn (Translation $translation): string => $translation->sourceRule, $migration->translations);
        self::assertSame($rules, array_values(array_unique($rules)));
        self::assertStringEndsWith(<<<'TOML'

            [source]
            paths = ["templates", "emails"]

            [twig.linter]
            version = "3.21"
            excludes = ["templates/admin/old.html.twig", "templates/legacy/**"]

            [twig.linter.rules]
            macro-argument-name = { enabled = true, level = "Error" }
            named-argument-name = { enabled = true, level = "Error" }
            named-argument-separator = { enabled = true, level = "Error" }
            variable-name = { enabled = true, level = "Error" }
            prefer-include-function = { enabled = true, level = "Error" }
            single-quotes = { enabled = true, level = "Error" }
            disallowed-filters = { enabled = true, level = "Error", names = ["raw", "spaceless"] }

            [twig.formatter]
            excludes = ["templates/admin/old.html.twig", "templates/legacy/**"]
            print-width = 1000
            tab-width = 4
            use-tabs = false

            TOML, (new ConfigWriter())->write($migration));

        $report = (new MarkdownReport())->render($migration);
        self::assertStringContainsString("mago twig:lint --fix --only twig-macro-argument-name,", $report);
        self::assertStringContainsString("\nmago twig:fmt\n", $report);
        self::assertStringContainsString('leaves out 1 templates one by one', $report);
        self::assertStringNotContainsString('PHP-CS-Fixer', $report);
        self::assertStringNotContainsString('`mago analyze`', $report);
    }

    public function testGivenPathsReplaceTheFinder(): void
    {
        $migration = $this->migrate($this->read(['templates/legacy']));

        self::assertSame(['templates/legacy'], $migration->paths);
        self::assertSame([], $migration->excludes);
    }

    public function testRulesThatFixNothingAreLeftOutUnlessAllowed(): void
    {
        putenv('ONLY_FIXABLE=1');
        try {
            $migration = $this->migrate($this->read());
        } finally {
            putenv('ONLY_FIXABLE');
        }

        self::assertArrayNotHasKey('twig-variable-name', $migration->lintRules());
        self::assertArrayHasKey('twig-single-quotes', $migration->lintRules());
        self::assertStringContainsString('`VariableNameRule`', implode("\n", $migration->differences));
        self::assertSame([], $migration->unsupported);
    }

    public function testTheDefaultsStandInForAConfiguration(): void
    {
        $config = (new ConfigReader(self::VENDOR.'/bin/twig-cs-fixer'))->read(null, self::PROJECT.'/templates');

        self::assertNotSame([], array_filter($config->rules, static fn (Rule $rule): bool => 'IncludeFunctionRule' === $rule->name()));
        self::assertSame([realpath(self::PROJECT.'/templates')], $config->directories);
        self::assertCount(4, $config->files);
    }

    public function testAnOldTwigKeepsTheNamedArgumentSeparatorSilent(): void
    {
        $rule = new Rule('TwigCsFixer\Rules\Function\NamedArgumentSeparatorRule');
        $migration = (new TwigCsFixerMigrator())->migrate(new Config([$rule], twigVersion: '3.10.0'), 'sample', __DIR__);

        self::assertSame('3.10', $migration->twigVersion);
        self::assertStringContainsString('Mago reports nothing while', $migration->translations[0]->notes[0]);
        // No rule for the formatter: nothing is set for it.
        self::assertStringNotContainsString('[twig.formatter]', (new ConfigWriter())->write($migration));
    }

    public function testParityComparesLinesAndFormatting(): void
    {
        $config = $this->read();
        $migration = $this->migrate($config);
        $parity = (new TwigCsFixerParityChecker(new TwigCsFixerRunner(self::VENDOR.'/bin/twig-cs-fixer'), self::VENDOR.'/bin/mago'))
            ->check($migration, $config, (string) realpath(self::PROJECT.'/.twig-cs-fixer.dist.php'), self::PROJECT);

        self::assertSame(3, $parity->files);
        // Neither tool reads it whole: its `{{b}}` counts nowhere.
        self::assertArrayHasKey('emails/broken.txt.twig', $parity->aborted);
        self::assertSame(['templates/page.html.twig'], $parity->changedFiles);

        $report = (new MarkdownReport())->render($migration, source: $parity);
        self::assertStringContainsString('files left out of both tables: ', $report);
        self::assertStringContainsString('`mago twig:fmt` ran on', $report);
        self::assertStringNotContainsString('PHP_CodeSniffer', $report);
    }

    public function testParityCountsWhatIsLeftAfterFormatting(): void
    {
        $config = (new ConfigReader(self::VENDOR.'/bin/twig-cs-fixer'))->read(null, self::PROJECT.'/templates', ['page.html.twig']);
        $migration = (new TwigCsFixerMigrator())->migrate($config, 'defaults', self::PROJECT.'/templates');
        $parity = (new TwigCsFixerParityChecker(new TwigCsFixerRunner(self::VENDOR.'/bin/twig-cs-fixer'), self::VENDOR.'/bin/mago'))->check($migration, $config, null, self::PROJECT.'/templates');

        self::assertSame([], $parity->aborted);
        self::assertSame([
            'EmptyLinesRule' => [0, 1, 0],
            'IncludeFunctionRule' => [1, 0, 0],
            'SingleQuoteRule' => [1, 0, 0],
        ], array_combine(
            array_map(static fn (Comparison $comparison): string => $comparison->sourceRules[0] ?? $comparison->magoCodes[0], $parity->comparisons),
            array_map(static fn (Comparison $comparison): array => [\count($comparison->matched), \count($comparison->sourceOnly), \count($comparison->magoOnly)], $parity->comparisons),
        ));
        self::assertSame([
            'BlockNameSpacingRule' => [1, 0],
            'DelimiterSpacingRule' => [2, 0],
            'OperatorSpacingRule' => [2, 0],
            // In a `trans` tag.
            'PunctuationSpacingRule' => [1, 1],
        ], array_map(static fn (array $counts): array => [$counts[0], \count($counts[1])], $parity->formatted));
    }
}
