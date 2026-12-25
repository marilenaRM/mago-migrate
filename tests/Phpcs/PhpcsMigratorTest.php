<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpcs;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\ProcessRunner;
use MagoMigrate\Phpcs\PhpcsMigrator;
use MagoMigrate\Phpcs\Ruleset;
use MagoMigrate\Phpcs\RulesetReader;
use MagoMigrate\Phpcs\Sniff;
use PHPUnit\Framework\TestCase;

final class PhpcsMigratorTest extends TestCase
{
    private const string VENDOR = __DIR__.'/../../vendor';

    private const string PROJECT = __DIR__.'/../Fixtures/phpcs/project';

    public function testAProjectRuleset(): void
    {
        $migration = $this->migrator()->migrate(self::PROJECT.'/phpcs.xml', composerJson: self::PROJECT.'/composer.json', workspace: self::PROJECT);

        self::assertSame('PHP_CodeSniffer ruleset phpcs.xml', $migration->source);
        self::assertSame(['src'], $migration->paths);
        self::assertSame(['**/Generated/**'], $migration->excludes);
        self::assertSame('8.2', $migration->phpVersion);
        self::assertSame(['Custom.Naming.NoFoo', 'The exclude-pattern `src/(A|B)\.php$`: a regular expression Mago\'s globs cannot say.'], $migration->unsupported);

        // The two sniffs share one rule, with one list.
        self::assertSame(['sizeof', 'error_log', 'print_r', 'var_dump'], $migration->lintRules()['disallowed-functions']['functions']);
        self::assertSame(['**/Legacy/**'], $migration->lintRules()['no-eval']['exclude']);
        self::assertSame(100, $migration->formatterSettings()['print-width']);
        self::assertSame(Status::Equivalent, $this->translation($migration, 'Squiz.Strings.ConcatenationSpacing')->status);
        self::assertContains('The ruleset silences `IncorrectOrder`; Mago does not.', $this->translation($migration, 'PSR12.Files.FileHeader')->notes);
    }

    public function testAnotherValueThanWhatMagoPrintsIsApproximate(): void
    {
        $migration = $this->migrator()->fromRuleset(new Ruleset('test', [
            new Sniff('Squiz.ControlStructures.ForEachLoopDeclaration', ['requiredSpacesAfterOpen' => '1'], ['requiredSpacesAfterOpen' => 0]),
            new Sniff('Generic.PHP.DiscourageGoto', ['other' => true], ['other' => false]),
        ]));

        self::assertSame(['Mago prints as `requiredSpacesAfterOpen` = 0 does.'], $migration->translations[0]->notes);
        self::assertSame(Status::Approximate, $migration->translations[0]->status);
        self::assertSame(['`other` = true is not translated.'], $migration->translations[1]->notes);
    }

    public function testTwoSniffsWantingOppositeSettings(): void
    {
        $migration = $this->migrator()->fromRuleset(new Ruleset('test', [
            new Sniff('SlevomatCodingStandard.Functions.RequireTrailingCommaInCall'),
            new Sniff('SlevomatCodingStandard.Functions.DisallowTrailingCommaInDeclaration'),
        ]));

        self::assertTrue($migration->formatterSettings()['trailing-comma']);
        self::assertSame(Status::Approximate, $migration->translations[1]->status);
        self::assertSame(['SlevomatCodingStandard.Functions.RequireTrailingCommaInCall sets `trailing-comma` the other way.'], $migration->translations[1]->notes);
    }

    public function testARuleTwoSniffsShareKeepsNoPathOfOne(): void
    {
        $migration = $this->migrator()->fromRuleset(new Ruleset('test', [
            new Sniff('Generic.Files.OneClassPerFile', excludePatterns: ['*/tests/*']),
            new Sniff('Generic.Files.OneTraitPerFile'),
        ]));

        self::assertArrayNotHasKey('exclude', $migration->lintRules()['single-class-per-file']);
        self::assertStringContainsString('The configuration keeps it from `*/tests/*`; Mago checks these files too.', implode(' ', $migration->translations[0]->notes));
    }

    public function testHiddenWarningsLeaveTheAbsoluteLimit(): void
    {
        $sniff = new Sniff('Generic.Files.LineLength', ['lineLimit' => '120', 'absoluteLineLimit' => '0']);
        self::assertSame(Status::Missing, $this->migrator()->fromRuleset(new Ruleset('test', [$sniff], warnings: false))->translations[0]->status);

        $sniff = new Sniff('Generic.Files.LineLength', ['lineLimit' => '120', 'absoluteLineLimit' => '150']);
        self::assertSame(['print-width' => 150], $this->migrator()->fromRuleset(new Ruleset('test', [$sniff], warnings: false))->translations[0]->formatterSettings);
    }

    public function testStandardsWithAMagoPackage(): void
    {
        $migration = $this->migrator()->fromRuleset(new Ruleset('test', [new Sniff('Drupal.Arrays.Array'), new Sniff('Drupal.Classes.ClassCreateInstance')]));

        self::assertCount(1, $migration->unsupported);
        self::assertStringContainsString('`drupal/mago`', $migration->unsupported[0]);
    }

    /**
     * Mago refuses a configuration with a rule or a setting it does not know.
     */
    public function testMagoAcceptsEverythingTheMappingWrites(): void
    {
        $directory = sys_get_temp_dir().'/mago-migrate-phpcs-config-'.bin2hex(random_bytes(6));
        mkdir($directory);
        try {
            foreach (['PSR12', 'PEAR', 'Squiz', 'Zend', 'SlevomatCodingStandard', __DIR__.'/../Fixtures/phpcs/generic.xml'] as $standard) {
                $migration = $this->migrator()->migrate($standard);
                self::assertSame([], $migration->unsupported);
                file_put_contents($directory.'/mago.toml', (new ConfigWriter())->write($migration));
                $process = new ProcessRunner();
                $rules = $process->run([(string) realpath(self::VENDOR.'/bin/mago'), '--config', $directory.'/mago.toml', '--no-version-check', '--colors', 'never', 'lint', '--list-rules', '--json'], $directory);
                foreach (array_keys($migration->lintRules()) as $rule) {
                    self::assertStringContainsString('"'.$rule.'"', $rules, $standard);
                }
            }
        } finally {
            unlink($directory.'/mago.toml');
            rmdir($directory);
        }
    }

    private function migrator(): PhpcsMigrator
    {
        return new PhpcsMigrator(new RulesetReader(self::VENDOR.'/bin/phpcs'));
    }

    private function translation(Migration $migration, string $code): Translation
    {
        foreach ($migration->translations as $translation) {
            if ($code === $translation->sourceRule) {
                return $translation;
            }
        }

        self::fail($code.' is not migrated.');
    }
}
