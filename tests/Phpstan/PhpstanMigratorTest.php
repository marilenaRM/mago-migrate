<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Phpstan\BridgeListing;
use MagoMigrate\Phpstan\Parameters;
use MagoMigrate\Phpstan\PhpstanMigrator;
use MagoMigrate\Report\MarkdownReport;
use PHPUnit\Framework\TestCase;

final class PhpstanMigratorTest extends TestCase
{
    private function listing(): BridgeListing
    {
        return new BridgeListing(
            ['/project/src', '/elsewhere/lib'],
            6,
            ['App\PHPStan\NoDumpRule'],
            [
                'PHPStan\Rules\Debug\DumpTypeRule' => 'a rule of PHPStan or one of its own extensions',
                'App\PHPStan\ClassRule' => 'virtual node PHPStan\Node\InClassNode is not supported',
            ],
        );
    }

    public function testBridgesCustomRulesAndReportsTheOthers(): void
    {
        $migration = (new PhpstanMigrator())->migrate(new Parameters(null), $this->listing(), '/project', 'vendor/marilena/mago-phpstan-bridge/worker.php', 'phpstan.neon');

        $statuses = array_map(static fn ($translation): array => [$translation->sourceRule, $translation->status], $migration->translations);
        self::assertSame([
            ['App\PHPStan\NoDumpRule', Status::Bridged],
            ['App\PHPStan\ClassRule', Status::Missing],
            ["PHPStan's own rules", Status::Missing],
        ], $statuses);
        self::assertSame(['mago-phpstan-bridge leaves it out: virtual node PHPStan\Node\InClassNode is not supported.'], $migration->translations[1]->notes);
        // The bridge's paths when PHPStan's parameters give none, relative to the project when inside it.
        self::assertSame(['src', '/elsewhere/lib'], $migration->paths);
    }

    public function testWritesTheBridgeAsAnExtensionHost(): void
    {
        $migration = (new PhpstanMigrator())->migrate(new Parameters(null), $this->listing(), '/project', '/opt/bridge/worker.php', '/project/phpstan.neon', ['app'], ['vendor'], '/project');
        $toml = (new ConfigWriter())->write($migration);

        self::assertStringContainsString("[source]\npaths = [\"app\"]\nincludes = [\"vendor\"]\n", $toml);
        self::assertStringContainsString(
            "[extension-hosts.phpstan]\ncommand = [\"php\", \"/opt/bridge/worker.php\"]\nworking-directory = \"/project\"\nenvironment = { MAGO_PHPSTAN_CONFIG = \"/project/phpstan.neon\" }\n",
            $toml,
        );
    }

    public function testIgnoresNothingWithoutALevel(): void
    {
        $migration = (new PhpstanMigrator())->migrate(new Parameters(null), null, '/project', null, 'phpstan.neon', magoCodes: ['invalid-argument']);

        self::assertSame([], $migration->analyzerIgnore);
    }

    /** Mago exits 0 on warnings, such as missing-return-type, and PHPStan fails on every error it reports. */
    public function testMagoFailsOnWhateverItReportsOnceTheOtherCodesAreIgnored(): void
    {
        $migration = (new PhpstanMigrator())->migrate(new Parameters(6), null, '/project', null, 'phpstan.neon', magoCodes: ['missing-return-type', 'mixed-argument']);

        self::assertSame(['mixed-argument'], $migration->analyzerIgnore);
        self::assertSame('Note', $migration->analyzerFailLevel);
        self::assertStringContainsString("\n[analyzer]\nminimum-fail-level = \"Note\"\n", (new ConfigWriter())->write($migration));
    }

    /** Mago then reports issues PHPStan has no counterpart for: they must not fail the run. */
    public function testMagoKeepsItsFailLevelWhenTheOtherCodesAreNotIgnored(): void
    {
        $ignoreErrors = [['identifier' => 'function.notFound']];
        $withoutLevel = (new PhpstanMigrator())->migrate(new Parameters(null, ignoreErrors: $ignoreErrors), $this->listing(), '/project', 'worker.php', 'phpstan.neon', magoCodes: ['mixed-argument']);
        $withoutCodes = (new PhpstanMigrator())->migrate(new Parameters(6, ignoreErrors: $ignoreErrors), null, '/project', null, 'phpstan.neon');

        foreach ([$withoutLevel, $withoutCodes] as $migration) {
            self::assertSame(['non-existent-function'], $migration->analyzerIgnore);
            self::assertNull($migration->analyzerFailLevel);
            self::assertStringNotContainsString('minimum-fail-level', (new ConfigWriter())->write($migration));
        }
    }

    public function testStartsNoWorkerWithoutCustomRules(): void
    {
        $listing = new BridgeListing(['/project/src'], 5, [], []);
        $migration = (new PhpstanMigrator())->migrate(new Parameters(5), $listing, '/project', '/opt/bridge/worker.php', 'phpstan.neon');

        self::assertSame([], $migration->extensionHosts);
    }

    public function testTranslatesTheLevelIntoAnalyzerCodesAndSettings(): void
    {
        $parameters = new Parameters(7, ['/project/src'], ['*/Legacy/*', __FILE__]);
        $migration = (new PhpstanMigrator())->migrate($parameters, null, '/project', null, 'phpstan.neon', magoCodes: ['invalid-argument', 'mixed-argument', 'missing-return-type', 'deprecated-method']);

        $argument = array_values(array_filter($migration->translations, static fn ($translation): bool => 'argument.type' === $translation->sourceRule))[0];
        self::assertSame(Status::Equivalent, $argument->status);
        self::assertNotContains('mixed-argument', $argument->analyzerCodes, 'Level 7 reports no mixed argument.');
        self::assertTrue($migration->analyzerSettings()['check-missing-type-hints']);
        // Codes no level-7 identifier maps to are ignored.
        self::assertSame(['mixed-argument', 'deprecated-method'], $migration->analyzerIgnore);
        self::assertSame(['src'], $migration->paths);
        // PHPStan's fnmatch `*` crosses directories; in Mago's globs only `**` does.
        self::assertSame(['**/Legacy/**'], $migration->excludes);
        // An excluded file is read for its types, as PHPStan still autoloads its classes.
        self::assertSame([__FILE__], $migration->includes);
        self::assertSame(['Custom rules: mago-phpstan-bridge is not installed, which runs them inside `mago analyze`.'], $migration->unsupported);
    }

    public function testTranslatesIgnoreErrorsByIdentifier(): void
    {
        $parameters = new Parameters(5, ignoreErrors: [
            '#^Foo#',
            ['identifier' => 'function.notFound'],
            ['identifier' => 'arguments.count', 'path' => '/project/src/Legacy.php'],
            ['message' => '#^Bar#', 'identifier' => 'return.type'],
            ['identifier' => 'missingType.callable'],
            ['identifier' => 'function.notFound', 'paths' => ['*/tests/*']],
        ]);
        $migration = (new PhpstanMigrator())->migrate($parameters, null, '/project', null, 'phpstan.neon');

        self::assertSame([
            'non-existent-function',
            ['code' => 'too-few-arguments', 'in' => ['src/Legacy.php']],
            ['code' => 'too-many-arguments', 'in' => ['src/Legacy.php']],
            ['code' => 'non-existent-function', 'in' => ['**/tests/**']],
        ], $migration->analyzerIgnore);
        self::assertStringStartsWith('3 `ignoreErrors` entries', $migration->unsupported[1]);

        $toml = (new ConfigWriter())->write($migration);
        self::assertStringContainsString("ignore = [\n    \"non-existent-function\",\n    { code = \"too-few-arguments\", in = [\"src/Legacy.php\"] },\n", $toml);
    }

    public function testIgnoresPhpDocBasedConditionsWhenPhpDocTypesAreNotCertain(): void
    {
        $codes = ['redundant-condition', 'redundant-condition-given-docblock-type'];
        $certain = (new PhpstanMigrator())->migrate(new Parameters(4), null, '/project', null, 'phpstan.neon', magoCodes: $codes);
        $uncertain = (new PhpstanMigrator())->migrate(new Parameters(4, treatPhpDocTypesAsCertain: false), null, '/project', null, 'phpstan.neon', magoCodes: $codes);

        self::assertSame([], $certain->analyzerIgnore);
        self::assertSame(['redundant-condition-given-docblock-type'], $uncertain->analyzerIgnore);
    }

    public function testCountsBridgedRulesInTheReport(): void
    {
        $markdown = (new MarkdownReport())->render((new PhpstanMigrator())->migrate(new Parameters(null), $this->listing(), '/project', 'worker.php', 'phpstan.neon'));

        self::assertStringContainsString('3 rules: 0 equivalent, 0 approximate, 1 run through mago-phpstan-bridge, 2 without a Mago check.', $markdown);
        self::assertStringContainsString('| App\PHPStan\NoDumpRule | bridged | `analyze:phpstan-bridge/*` |', $markdown);
    }
}
