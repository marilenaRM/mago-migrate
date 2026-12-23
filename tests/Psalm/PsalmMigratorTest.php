<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Psalm;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Psalm\Config;
use MagoMigrate\Psalm\ConfigReader;
use MagoMigrate\Psalm\PsalmMigrator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PsalmMigratorTest extends TestCase
{
    private const array MAGO_CODES = ['non-existent-class', 'non-existent-function', 'mixed-argument', 'invalid-callable', 'possibly-null-argument', 'invalid-argument', 'less-specific-argument', 'never-return', 'implicit-to-string-cast', 'mixed-array-assignment', 'invalid-iterator'];

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/mago-migrate-psalm-'.bin2hex(random_bytes(4));
        foreach (['src/Domain', 'src/Legacy', 'vendor'] as $directory) {
            mkdir($this->directory.'/'.$directory, recursive: true);
        }
        $this->directory = (string) realpath($this->directory);
        foreach (['src/a.php', 'src/Domain/b.php', 'src/Legacy/c.php'] as $file) {
            touch($this->directory.'/'.$file);
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->directory));
    }

    /**
     * @return iterable<string, array{string, bool, bool, bool}>
     */
    public static function errorLevels(): iterable
    {
        yield 'level 1 fails on mixed' => ['errorLevel="1"', true, true, true];
        yield 'level 2, the default' => ['', false, true, true];
        yield 'level 3' => ['errorLevel="3"', false, true, true];
        yield 'level 4 drops the Possibly issues' => ['errorLevel="4"', false, false, true];
        yield 'level 8 keeps what is always an error' => ['errorLevel="8"', false, false, true];
        yield 'mixed issues hidden' => ['errorLevel="1" reportMixedIssues="false"', false, true, true];
    }

    #[DataProvider('errorLevels')]
    public function testTheErrorLevelChoosesTheIssues(string $attributes, bool $mixed, bool $possibly, bool $undefined): void
    {
        $migration = $this->migrate($attributes);

        self::assertSame([$mixed, $possibly, $undefined], [
            null !== $this->find($migration, 'MixedArgument'),
            null !== $this->find($migration, 'PossiblyNullArgument'),
            null !== $this->find($migration, 'UndefinedClass'),
        ]);
        self::assertSame(!$mixed, \in_array('mixed-argument', $migration->analyzerIgnore, true));
        self::assertContains('never-return', $migration->analyzerIgnore, 'Psalm has no issue for it.');
    }

    public function testOptionsTurnTheirIssuesAndSettingsOn(): void
    {
        self::assertNull($this->find($this->migrate(''), 'MissingThrowsDocblock'));
        self::assertNull($this->find($this->migrate('findUnusedCode="false"'), 'UnusedParam'));
        self::assertNotNull($this->find($this->migrate('findUnusedCode="false" findUnusedVariablesAndParams="true"'), 'UnusedParam'));

        $settings = $this->migrate('checkForThrowsDocblock="true" ensureOverrideAttribute="false" ensureArrayIntOffsetsExist="1"', '<ignoreExceptions><class name="\A"/><class name="G" onlyGlobalScope="true"/><classAndDescendants name="B"/></ignoreExceptions>')->analyzerSettings();

        self::assertTrue($settings['check-throws']);
        self::assertSame(['A'], $settings['unchecked-exception-classes']);
        self::assertSame(['B'], $settings['unchecked-exceptions']);
        self::assertTrue($settings['strict-array-index-existence']);
        self::assertArrayNotHasKey('check-missing-override', $settings);
    }

    public function testAnErrorBelowASuppressedDirectoryListsTheRest(): void
    {
        $migration = $this->migrate('', '<issueHandlers><UndefinedFunction errorLevel="suppress"><errorLevel type="error"><directory name="src/Domain"/></errorLevel></UndefinedFunction></issueHandlers>');

        self::assertContains(['code' => 'non-existent-function', 'in' => ['src/Legacy', 'src/a.php']], $migration->analyzerIgnore);
        self::assertStringContainsString('A file or directory added there later is not ignored', implode("\n", $migration->differences));
    }

    public function testASuppressedDirectoryIsIgnoredAsAWhole(): void
    {
        $migration = $this->migrate('', '<issueHandlers><UndefinedFunction><errorLevel type="suppress"><directory name="src/Legacy"/></errorLevel></UndefinedFunction></issueHandlers>');

        self::assertContains(['code' => 'non-existent-function', 'in' => ['src/Legacy']], $migration->analyzerIgnore);
        self::assertStringNotContainsString('A file or directory added there later', implode("\n", $migration->differences));
    }

    public function testTheHandlerOfAParentIssueDecidesForItsChildren(): void
    {
        $migration = $this->migrate('', '<issueHandlers><InvalidArgument errorLevel="suppress"/></issueHandlers>');

        self::assertNull($this->find($migration, 'PossiblyNullArgument'));
        self::assertContains('possibly-null-argument', $migration->analyzerIgnore);
    }

    public function testACodeStaysOnWhileAnotherIssueNeedsIt(): void
    {
        $migration = $this->migrate('', '<issueHandlers><NullFunctionCall errorLevel="suppress"/></issueHandlers>');

        self::assertNull($this->find($migration, 'NullFunctionCall'));
        self::assertNotContains('invalid-callable', $migration->analyzerIgnore);
        self::assertMatchesRegularExpression('/`invalid-callable`, kept for `[^;]*`InvalidFunctionCall`[^;]*: also reports [^;]*`NullFunctionCall`/', implode("\n", $migration->differences));
    }

    public function testTheOtherCodesMagoGivesAnIssueStayOnWithIt(): void
    {
        // implicit-to-string-cast belongs to no other issue, mixed-array-assignment does.
        $migration = $this->migrate('errorLevel="3"');

        self::assertNotContains('implicit-to-string-cast', $migration->analyzerIgnore);
        self::assertContains('mixed-array-assignment', $migration->analyzerIgnore);
        self::assertContains('implicit-to-string-cast', $this->migrate('errorLevel="5"')->analyzerIgnore);
    }

    /** Mago exits 0 on warnings, and Psalm fails on every issue left on. */
    public function testMagoFailsOnWhateverItReports(): void
    {
        $migration = $this->migrate('');

        self::assertSame('Note', $migration->analyzerFailLevel);
        self::assertStringContainsString("\n[analyzer]\nminimum-fail-level = \"Note\"\n", (new ConfigWriter())->write($migration));
    }

    public function testIssuesAboutMixedAreIgnoredWithTheMixedIssues(): void
    {
        $entry = ['code' => 'invalid-iterator', 'pattern' => 'resolved to type `(mixed|nonnull)`'];

        self::assertContains($entry, $this->migrate('errorLevel="3"')->analyzerIgnore);
        self::assertNotContains($entry, $this->migrate('errorLevel="1"')->analyzerIgnore);
    }

    public function testThePluginsPsalmEnablesForTheLibrariesAreListed(): void
    {
        file_put_contents($this->directory.'/composer.json', '{"require": {"php": "^8.2", "symfony/polyfill-mbstring": "*", "doctrine/orm": "^3"}, "require-dev": {"phpunit/phpunit": "^12"}}');

        $migration = $this->migrate('');
        $unsupported = implode("\n", $migration->unsupported);
        self::assertStringContainsString('`Weirdan\DoctrinePsalmPlugin\Plugin`, `Psalm\PhpUnitPlugin\Plugin`', $unsupported);
        self::assertStringNotContainsString('SymfonyPsalmPlugin', $unsupported);
        self::assertStringNotContainsString('loadLibraryPlugins', implode("\n", $this->migrate('loadLibraryPlugins="false"')->unsupported));

        self::assertStringContainsString('from PHP 8.3 only', implode("\n", $migration->differences));
        self::assertStringNotContainsString('from PHP 8.3 only', implode("\n", $this->migrate('phpVersion="8.3"')->differences));
    }

    public function testForbiddenFunctionsAndExcludedPathsReachTheLinter(): void
    {
        $rules = $this->migrate('', '<forbiddenFunctions><function name="\Dd"/></forbiddenFunctions><issueHandlers><ForbiddenCode><errorLevel type="suppress"><file name="src/a.php"/></errorLevel></ForbiddenCode></issueHandlers>')->lintRules();

        self::assertSame(['enabled' => true, 'level' => 'Error', 'exclude' => ['src/a.php'], 'functions' => ['shell_exec', 'var_dump', 'dd']], $rules['disallowed-functions']);
    }

    public function testWhatIsNotTranslatedIsListed(): void
    {
        $unsupported = implode("\n", $this->migrate('memoizeMethodCallResults="true" errorBaseline="b.xml" sealAllMethods="true"', <<<'XML'
            <plugins><pluginClass class="Acme\Plugin"/></plugins>
            <stubs><file name="a.phpstub"/></stubs>
            <issueHandlers>
                <UndefinedClass><errorLevel type="suppress"><referencedClass name="Foo\Bar"/></errorLevel></UndefinedClass>
                <PluginIssue name="AcmeIssue" errorLevel="suppress"/>
            </issueHandlers>
            XML)->unsupported);

        foreach (['`Acme\Plugin`', '`<stubs>`', '`Foo\Bar`', '`AcmeIssue`', '`memoizeMethodCallResults="true"`', 'b.xml'] as $expected) {
            self::assertStringContainsString($expected, $unsupported);
        }
        self::assertStringNotContainsString('sealAllMethods', $unsupported);
    }

    public function testThePhpVersionFallsBackToTheComposerJson(): void
    {
        self::assertSame('8.2', $this->migrate('phpVersion="8.2.1"')->phpVersion);
        self::assertNull($this->migrate('')->phpVersion);

        file_put_contents($this->directory.'/composer.json', '{"require": {"php": "^8.3 || ^8.4"}}');
        self::assertSame('8.3', $this->migrate('')->phpVersion);
    }

    public function testTheWorkspaceItselfAsProjectDirectory(): void
    {
        file_put_contents($this->directory.'/psalm.xml', '<psalm><projectFiles><directory name="."/><ignoreFiles><directory name="vendor"/><directory name="absent"/></ignoreFiles></projectFiles></psalm>');
        $migration = $this->migrateConfig((new ConfigReader())->read($this->directory.'/psalm.xml'));

        self::assertSame(['.'], $migration->paths);
        self::assertSame(['vendor'], $migration->includes);
    }

    private function migrate(string $attributes, string $elements = ''): Migration
    {
        file_put_contents($this->directory.'/psalm.xml', \sprintf('<?xml version="1.0"?><psalm xmlns="https://getpsalm.org/schema/config" %s><projectFiles><directory name="src"/><ignoreFiles><directory name="vendor"/></ignoreFiles></projectFiles>%s</psalm>', $attributes, $elements));

        return $this->migrateConfig((new ConfigReader())->read($this->directory.'/psalm.xml'));
    }

    private function migrateConfig(Config $config): Migration
    {
        return (new PsalmMigrator())->migrate($config, 'psalm.xml', $this->directory, magoCodes: self::MAGO_CODES);
    }

    private function find(Migration $migration, string $issue): ?Translation
    {
        foreach ($migration->translations as $translation) {
            if ($issue === $translation->sourceRule) {
                return $translation;
            }
        }

        return null;
    }
}
