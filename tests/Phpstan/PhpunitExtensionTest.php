<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\PhpstanLevelParityChecker;
use MagoMigrate\Parity\PhpstanRunner;
use MagoMigrate\Phpstan\BridgeListing;
use MagoMigrate\Phpstan\Parameters;
use MagoMigrate\Phpstan\PhpstanMigrator;
use PHPUnit\Framework\TestCase;

final class PhpunitExtensionTest extends TestCase
{
    private const string WORKER = 'vendor/friendsofmago/mago-phpunit/resources/worker.php';

    /** phpstan-phpunit's parameters without strict rules nor bleeding edge. */
    private const array DEFAULTS = [
        'assertSameBooleanExpected' => true,
        'assertSameNullExpected' => true,
        'assertSameWithCount' => true,
        'classCoversExists' => true,
        'classMethodCoversExists' => true,
        'mockMethodCall' => true,
        'noMissingSpaceInClassAnnotation' => true,
        'noMissingSpaceInMethodAnnotation' => true,
        'shouldCallParentMethods' => true,
        'dataProviderDeclaration' => true,
        'attributeRequiresPhpVersion' => true,
        'assertEqualsIsDiscouraged' => [true, false, false],
        'assertEmptyIsDiscouraged' => [true, false, false],
        'dataProviderData' => [true, false],
        'classAttributeRequiresPhpVersion' => [true, false],
        'emptyDataProvider' => [true, false],
    ];

    public function testRunsMagoPhpunitAndTurnsOffWhatPhpstanDoesNotCheck(): void
    {
        $migration = $this->migrate(Parameters::fromArray(['level' => 3, 'phpunit' => self::DEFAULTS]), self::WORKER);

        self::assertCount(11, $this->rules($migration));
        self::assertNotContains(Status::Missing, array_column($this->rules($migration), 'status'));
        // Level 3 reports no assertion that always passes, and the data sets are bleeding edge.
        self::assertContains('phpunit/redundant-assertion', $migration->analyzerIgnore);
        self::assertContains('phpunit/data-provider-mismatch', $migration->analyzerIgnore);
        self::assertContains('phpunit/mock-invalid-return', $migration->analyzerIgnore);
        self::assertNotContains('phpunit/mock-call-on-plain-type', $migration->analyzerIgnore);
        self::assertNotContains('phpunit/invalid-data-provider', $migration->analyzerIgnore);

        $toml = (new ConfigWriter())->write($migration);
        self::assertStringContainsString("[linter.rules]\n\"phpunit/use-specific-assertions\" = { enabled = true, level = \"Error\" }\n\"phpunit/assertion-style-static\" = { enabled = false }\n\"phpunit/strict-assertions\" = { enabled = false }\n", $toml);
        self::assertStringContainsString("[extension-hosts.phpunit]\ncommand = [\"php\", \"-d\", \"xdebug.mode=off\", \"-d\", \"pcov.enabled=0\", \"".self::WORKER."\"]\n", $toml);
        // Mago's own PHPUnit rules would report the same code twice.
        self::assertStringNotContainsString('integrations', $toml);
    }

    public function testRecommendsMagoPhpunitWhenItIsNotInstalled(): void
    {
        $migration = $this->migrate(Parameters::fromArray(['level' => 6, 'phpunit' => self::DEFAULTS, 'checkFunctionNameCase' => true]), null);

        self::assertSame([], $migration->extensionHosts);
        self::assertSame([], $migration->analyzerIgnore);
        self::assertStringNotContainsString('phpunit/', (new ConfigWriter())->write($migration));
        self::assertStringContainsString('without friendsofmago/mago-phpunit', implode(' ', $migration->unsupported));
        self::assertCount(11, $this->rules($migration));
        foreach ($this->rules($migration) as $rule) {
            self::assertSame(Status::Missing, $rule->status);
            self::assertStringContainsString('install friendsofmago/mago-phpunit', $rule->notes[0]);
        }
    }

    public function testLeavesAProjectWithoutPhpstanPhpunitAlone(): void
    {
        $migration = $this->migrate(new Parameters(6), self::WORKER);

        self::assertSame([], $migration->extensionHosts);
        self::assertSame([], $this->rules($migration));
        self::assertSame([], $migration->lintDefaults);
    }

    /** The configuration may include extension.neon, for the types, without rules.neon. */
    public function testReportsNothingForTheRulesPhpstanDoesNotRun(): void
    {
        $listing = new BridgeListing([], 1, [], ['PHPStan\Rules\PHPUnit\MockMethodCallRule' => 'a rule of PHPStan or one of its own extensions']);
        $migration = $this->migrate(Parameters::fromArray(['level' => 1, 'phpunit' => self::DEFAULTS]), self::WORKER, $listing);

        self::assertSame(['PHPStan\Rules\PHPUnit\MockMethodCallRule'], array_column($this->rules($migration), 'sourceRule'));
        self::assertContains('phpunit/missing-parent-call', $migration->analyzerIgnore);
        self::assertNotContains('phpunit/mock-undefined-method', $migration->analyzerIgnore);
        self::assertSame(['phpunit/assertion-style-static', 'phpunit/strict-assertions', 'phpunit/use-specific-assertions'], array_keys($migration->lintDefaults));
    }

    public function testTranslatesIgnoreErrorsByIdentifier(): void
    {
        $parameters = Parameters::fromArray(['level' => null, 'phpunit' => self::DEFAULTS, 'ignoreErrors' => [
            ['identifier' => 'phpunit.callParent', 'path' => '/project/tests/Legacy.php'],
            // A lint rule: `[analyzer] ignore` has no say.
            ['identifier' => 'phpunit.assertTrue'],
        ]]);
        $migration = $this->migrate($parameters, self::WORKER);

        self::assertContains(['code' => 'phpunit/missing-parent-call', 'in' => ['tests/Legacy.php']], $migration->analyzerIgnore);
        self::assertStringContainsString('1 `ignoreErrors` entries', implode("\n", $migration->unsupported));
    }

    /**
     * On PHPUnit 10 and 11, PHPStan reports a tag on the class or method under it, and Mago the tag:
     * messages as both tools print them on PHPUnit 11, the fixtures running on PHPUnit 12.
     */
    public function testMatchesTheTagsWhateverTheirLine(): void
    {
        $file = '/project/tests/CoversTest.php';
        $phpstan = [
            new Finding($file, 15, 'phpunit.coversInterface', '@covers value \T\Mailer references an interface.'),
            new Finding($file, 15, 'phpunit.covers', '@covers value \T\Nowhere references an invalid class or function.'),
            new Finding($file, 15, 'phpunit.invalidPhpDoc', 'Annotation "@covers\T\Service" is invalid, "@covers" should be followed by a space and a value.'),
            new Finding($file, 22, 'phpunit.coversMethod', '@covers value \T\Service::missing references an invalid method.'),
            new Finding($file, 22, 'phpunit.coversDuplicate', 'Class already @covers \T\Service so the method @covers is redundant.'),
            new Finding($file, 31, 'phpunit.dataProviderMethod', '@dataProvider missing related method not found.'),
            new Finding($file, 40, 'phpunit.coversMethod', '@covers value \T\Service::other references an invalid method.'),
        ];
        $mago = [
            new Finding($file, 10, 'phpunit/invalid-covers', '@covers \T\Nowhere doesn\'t name a class or function that exists.'),
            new Finding($file, 11, 'phpunit/invalid-covers', '@covers \T\Mailer names an interface, which doesn\'t have any code.'),
            new Finding($file, 13, 'phpunit/annotation-without-value', '@covers must be followed by a space and a value.'),
            new Finding($file, 18, 'phpunit/redundant-covers', 'The class already has @covers \T\Service, so this tag is redundant.'),
            new Finding($file, 19, 'phpunit/invalid-covers', '@covers \T\Service::missing names a method that doesn\'t exist.'),
            new Finding($file, 29, 'phpunit/invalid-data-provider', 'The data provider missing() doesn\'t exist.'),
        ];
        $checker = new PhpstanLevelParityChecker(new PhpstanRunner('phpstan'), new MagoRunner('mago'));

        $sourceOnly = $magoOnly = [];
        foreach ($checker->compare($phpstan, $mago, new Parameters(5), ['phpunit']) as $comparison) {
            $sourceOnly = [...$sourceOnly, ...$comparison->sourceOnly];
            $magoOnly = [...$magoOnly, ...$comparison->magoOnly];
        }
        self::assertSame([40], array_column($sourceOnly, 'line'));
        self::assertSame([], $magoOnly);
    }

    /** Runs both tools: an equivalent rule finds the same, and the others differ as their note tells. */
    public function testTheFixturesShowWhatTheNotesSay(): void
    {
        $root = \dirname(__DIR__, 2);
        $workspace = $root.'/tests/Fixtures/phpstan-phpunit';
        $config = $workspace.'/phpstan.neon';
        $phpstan = $root.'/vendor/bin/phpstan';
        $mago = new MagoRunner($root.'/vendor/bin/mago');
        $parameters = Parameters::read($phpstan, $config, $workspace);

        $migration = (new PhpstanMigrator())->migrate($parameters, null, $workspace, null, $config, includes: [$root.'/vendor/phpunit'], workingDirectory: $workspace, magoCodes: $mago->analyzerCodes(), counterparts: ['phpunit' => $root.'/'.self::WORKER]);
        $rules = $this->rules($migration);
        self::assertCount(16, $rules);
        self::assertSame(
            ['PHPStan\Rules\PHPUnit\AssertSameWithCountRule', 'PHPStan\Rules\PHPUnit\ShouldCallParentMethodsRule'],
            array_values(array_map(static fn (Translation $rule): string => $rule->sourceRule, array_filter($rules, static fn (Translation $rule): bool => Status::Equivalent === $rule->status))),
        );

        $actual = [];
        foreach ((new PhpstanLevelParityChecker(new PhpstanRunner($phpstan), $mago))->check($migration, $parameters, $config, $workspace) as $comparison) {
            $check = $comparison->sourceRules[0] ?? $comparison->magoCodes[0];
            if (1 === preg_match('/^phpunit|^argument|nameCase$|alreadyNarrowedType$/', $check)) {
                $actual[$check] = [self::locations($comparison->matched), self::locations($comparison->sourceOnly), self::locations($comparison->magoOnly)];
            }
        }
        ksort($actual);

        self::assertSame([
            // The class of DataProviderExternal is not a class-string: Mago reports the provider, below.
            'argument.type' => [['Providers.php:65'], ['Providers.php:94'], []],
            // An empty data set.
            'arguments.count' => [['Providers.php:67', 'Providers.php:79'], ['Providers.php:66'], []],
            'method.nameCase' => [['Providers.php:44'], [], []],
            'phpunit.assertCount' => [['Assertions.php:41', 'Assertions.php:42'], [], []],
            'phpunit.assertEmpty' => [['Assertions.php:47', 'Assertions.php:48', 'Assertions.php:55'], [], []],
            // Outside a test method, as assertTrue below.
            'phpunit.assertEquals' => [['Assertions.php:43', 'Assertions.php:46'], ['Assertions.php:54'], []],
            'phpunit.assertFalse' => [['Assertions.php:39'], [], []],
            'phpunit.assertNull' => [['Assertions.php:40'], [], []],
            'phpunit.assertTrue' => [['Assertions.php:38'], ['Assertions.php:53'], []],
            'phpunit.callParent' => [['Assertions.php:9'], [], []],
            // PHPUnit 12 ignores annotations: only PHPStan still checks them.
            'phpunit.covers' => [[], ['Covers.php:15', 'Covers.php:22'], []],
            'phpunit.coversDuplicate' => [[], ['Covers.php:22'], []],
            'phpunit.coversInterface' => [[], ['Covers.php:15'], []],
            'phpunit.coversMethod' => [[], ['Covers.php:22'], []],
            'phpunit.dataProviderClass' => [['Providers.php:94'], [], []],
            'phpunit.dataProviderEmpty' => [['Providers.php:89'], [], []],
            'phpunit.dataProviderMethod' => [['Providers.php:14'], ['Covers.php:31'], []],
            'phpunit.dataProviderPublic' => [['Providers.php:20'], [], []],
            'phpunit.invalidPhpDoc' => [[], ['Covers.php:15', 'Covers.php:22', 'Covers.php:31'], []],
            'phpunit.mockMethod' => [['Mocks.php:15', 'Mocks.php:16', 'Mocks.php:18'], [], []],
            'phpunit/incomplete-requires-version' => [[], [], ['Providers.php:106']],
            // A provider that is not static.
            'phpunit/invalid-data-provider' => [[], [], ['Providers.php:32']],
            'phpunit/requires-without-operator' => [[], [], ['Providers.php:100', 'Providers.php:119']],
            // An integer compared to a string.
            'phpunit/strict-assertions' => [[], [], ['Assertions.php:45']],
            'staticMethod.alreadyNarrowedType' => [['Assertions.php:60', 'Assertions.php:61'], [], []],
        ], $actual);
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    private static function locations(array $findings): array
    {
        return array_map(static fn (Finding $finding): string => basename($finding->file).':'.$finding->line, $findings);
    }

    private function migrate(Parameters $parameters, ?string $worker, ?BridgeListing $listing = null): Migration
    {
        return (new PhpstanMigrator())->migrate($parameters, $listing, '/project', null, 'phpstan.neon', counterparts: null === $worker ? [] : ['phpunit' => $worker]);
    }

    /**
     * @return list<Translation>
     */
    private function rules(Migration $migration): array
    {
        return array_values(array_filter($migration->translations, static fn (Translation $translation): bool => str_starts_with($translation->sourceRule, 'PHPStan\Rules\PHPUnit\\')));
    }
}
