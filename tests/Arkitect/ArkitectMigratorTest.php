<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Arkitect;

use MagoMigrate\Arkitect\ArkitectMigrator;
use MagoMigrate\Extension\ArkitectExtension;
use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use PHPUnit\Framework\TestCase;

final class ArkitectMigratorTest extends TestCase
{
    private const string CONFIG = __DIR__.'/../Fixtures/phparkitect/phparkitect.php';

    /** @var list<string> */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            exec('rm -rf '.escapeshellarg($directory));
        }
    }

    public function testDependencyRulesOnNamespacesGoToGuard(): void
    {
        $translations = (new ArkitectMigrator())->migrate(self::CONFIG)->translations;

        self::assertSame(
            ['App\Infra', 'App\Infra\**', 'App\Ui', 'App\Ui\**'],
            array_column($translations[0]->guardRestrictions, 'dependency'),
        );
        self::assertSame([['App\Domain\\']], array_column($translations[0]->guardRestrictions, 'deny-from', 'dependency') === [] ? [] : array_values(array_unique(array_column($translations[0]->guardRestrictions, 'deny-from'), \SORT_REGULAR)));

        // A class may use its own namespace: one rule per namespace.
        self::assertSame(['App\Domain\Service\\', 'App\Domain\Service\Rounding\\'], array_column($translations[1]->guardRules, 'namespace'));
        self::assertContains('App\Domain\Service\Rounding\*', $translations[1]->guardRules[1]['permit']);
        self::assertNotContains('App\Domain\Service\*', $translations[1]->guardRules[1]['permit']);
        self::assertContains('@native', $translations[1]->guardRules[0]['permit']);

        self::assertSame(['App\Application\\'], array_column($translations[2]->guardRules, 'namespace'));
        self::assertSame(['App', 'App\**', 'Psr\Log', 'Psr\Log\**', '@native', ['path' => '@all', 'kinds' => ['function', 'constant']]], $translations[2]->guardRules[0]['permit']);

        foreach ([0, 1, 2] as $position) {
            self::assertSame(Status::Approximate, $translations[$position]->status);
            self::assertContains(ArkitectMigrator::GUARD_PLUGIN, $translations[$position]->notes);
        }
    }

    public function testEverythingElseGoesToThePlugin(): void
    {
        $migration = (new ArkitectMigrator())->migrate(self::CONFIG);

        // An exclusion inside the denied namespace, a wildcard, structure: no guard rule.
        foreach (\array_slice($migration->translations, 3) as $translation) {
            self::assertSame([], $translation->guardRestrictions, $translation->sourceRule);
            self::assertSame([], $translation->guardRules, $translation->sourceRule);
            self::assertSame(Status::Equivalent, $translation->status, $translation->sourceRule);
        }
        $environment = $migration->extensionHosts[ArkitectMigrator::EXTENSION_HOST]['environment'][ArkitectExtension::VARIABLE];
        self::assertSame(['config' => 'phparkitect.php', 'guarded' => ['1' => [0], '2' => [0], '3' => [0]]], json_decode($environment, true));
        self::assertSame([1 => [0], 2 => [0], 3 => [0]], ArkitectExtension::guarded($environment));
    }

    public function testWithoutThePluginOnlyGuardRulesAreChecked(): void
    {
        $migration = (new ArkitectMigrator())->migrate(self::CONFIG, null);

        self::assertSame([Status::Approximate, Status::Approximate, Status::Approximate], array_map(static fn (Translation $translation): Status => $translation->status, \array_slice($migration->translations, 0, 3)));
        self::assertContains(ArkitectMigrator::GUARD_MISSING, $migration->translations[0]->notes);
        foreach (\array_slice($migration->translations, 3) as $translation) {
            self::assertSame(Status::Missing, $translation->status, $translation->sourceRule);
        }
        self::assertSame([], $migration->extensionHosts);
    }

    public function testPerimeterRulesComeWithADefaultForTheRestOfTheCode(): void
    {
        $migration = (new ArkitectMigrator())->migrate(self::CONFIG);

        self::assertSame([['namespace' => 'App\\', 'permit' => ['@all'], 'reason' => 'Not checked by phpArkitect.']], $migration->perimeterDefaults);
        self::assertSame(['src'], $migration->paths);
        self::assertSame(['src/Generated/**'], $migration->excludes);

        $toml = (new ConfigWriter())->write($migration);
        self::assertStringContainsString(<<<'TOML'
            [[guard.perimeter.rules]]
            namespace = "App\\Application\\"
            permit = ["App", "App\\**", "Psr\\Log", "Psr\\Log\\**", "@native", { path = "@all", kinds = ["function", "constant"] }]
            reason = "phpArkitect rule #3."
            TOML, $toml);
        self::assertStringContainsString("[guard]\nexcludes = [\"src/Generated/**\"]\n", $toml);
    }

    public function testOverlappingPerimeterRulesLeaveTheLaterOneToThePlugin(): void
    {
        $migration = (new ArkitectMigrator())->migrate($this->config(<<<'PHP'
            Rule::allClasses()->that(new ResideInOneOfTheseNamespaces('App\Domain'))->should(new NotHaveDependencyOutsideNamespace('App\Domain'))->because('a'),
            Rule::allClasses()->that(new ResideInOneOfTheseNamespaces('App\Domain\Service'))->should(new DependsOnlyOnTheseNamespaces(['App\Domain\Model']))->because('b'),
            Rule::allClasses()->that(new ResideInOneOfTheseNamespaces('App\*'))->should(new NotDependsOnTheseNamespaces(['App\Infra']))->because('c'),
            Rule::allClasses()->except('App\Domain\Model\Order')->that(new ResideInOneOfTheseNamespaces('App\Domain'))->should(new NotDependsOnTheseNamespaces(['App\Infra']))->because('d'),
            Rule::allClasses()->that(new ResideInOneOfTheseNamespaces('App\Domain'))->should(new NotDependsOnTheseNamespaces(['App\*\Db']))->because('e'),
            Rule::allClasses()->that(new ResideInOneOfTheseNamespaces('App\Ui'))->should(new DependsOnlyOnTheseNamespaces(['App\Ui']))->andShould(new NotHaveDependencyOutsideNamespace('App'))->because('f'),
            Rule::allClasses()->that(new ResideInOneOfTheseNamespaces('App\domain'))->should(new NotHaveDependencyOutsideNamespace('App'))->because('g'),
            PHP));
        $translations = $migration->translations;

        self::assertCount(1, $translations[0]->guardRules);
        // Two shoulds of one rule on the same namespaces: Mago would apply one, so the second goes to the plugin.
        self::assertSame(['App\Ui\\', 'App\Ui\Controller\\'], array_column($translations[5]->guardRules, 'namespace'));
        self::assertSame([0], ArkitectExtension::guarded($migration->extensionHosts[ArkitectMigrator::EXTENSION_HOST]['environment'][ArkitectExtension::VARIABLE])[6]);
        // phpArkitect compares namespaces case-sensitively: `App\domain` is not `App\Domain`.
        self::assertSame(['App\domain\\'], array_column($translations[6]->guardRules, 'namespace'));
        foreach ([1, 2, 3, 4] as $position) {
            self::assertSame([], [...$translations[$position]->guardRules, ...$translations[$position]->guardRestrictions], $translations[$position]->sourceRule);
            self::assertSame(Status::Equivalent, $translations[$position]->status);
        }
        self::assertSame('Rule #4: classes that reside in one of these namespaces: App\Domain except App\Domain\Model\Order should not depend on these namespaces: App\Infra', $translations[3]->sourceRule);
    }

    public function testANamespaceDifferingOnlyByCaseGetsNoPerimeterRuleOfItsOwn(): void
    {
        $source = sys_get_temp_dir().'/mago-migrate-arkitect-'.bin2hex(random_bytes(4));
        mkdir($source);
        $this->directories[] = $source;
        file_put_contents($source.'/Pricing.php', "<?php\nnamespace App\\Domain\\Service\\Rounding;\nfinal class Pricing {}\n");
        file_put_contents($source.'/Legacy.php', "<?php\nnamespace App\\Domain\\SERVICE\\Legacy;\nfinal class Legacy {}\n");

        $translations = (new ArkitectMigrator())->migrate($this->config(<<<'PHP'
            Rule::allClasses()->that(new ResideInOneOfTheseNamespaces('App\Domain\Service'))->should(new DependsOnlyOnTheseNamespaces(['App\Domain\Model']))->because('a'),
            PHP, $source))->translations;

        // phpArkitect compares namespaces case-sensitively: `App\Domain\SERVICE\Legacy` is not under `App\Domain\Service`.
        self::assertSame(['App\Domain\Service\\', 'App\Domain\Service\Rounding\\'], array_column($translations[0]->guardRules, 'namespace'));
    }

    public function testAnExpressionNoFixtureCoversIsApproximate(): void
    {
        $translations = (new ArkitectMigrator())->migrate($this->config(<<<'PHP'
            Rule::allClasses()->that(new ResideInOneOfTheseNamespaces('App\Domain'))->should(new \Arkitect\Expression\ForClasses\ContainDocBlockLike('@internal'))->because('a'),
            PHP))->translations;

        self::assertSame(Status::Approximate, $translations[0]->status);
        self::assertSame(['ContainDocBlockLike is run by the plugin as phpArkitect runs it, on the classes as Mago reads them; no fixture proves it.'], $translations[0]->notes);
    }

    /** A configuration of the fixture's code, or of another directory's, with other rules. */
    private function config(string $rules, string $code = __DIR__.'/../Fixtures/phparkitect/src'): string
    {
        $directory = sys_get_temp_dir().'/mago-migrate-arkitect-'.bin2hex(random_bytes(4));
        mkdir($directory);
        $this->directories[] = $directory;
        $file = $directory.'/phparkitect.php';
        $source = var_export((string) realpath($code), true);
        file_put_contents($file, <<<PHP
            <?php
            use Arkitect\\ClassSet;
            use Arkitect\\CLI\\Config;
            use Arkitect\\Expression\\ForClasses\\DependsOnlyOnTheseNamespaces;
            use Arkitect\\Expression\\ForClasses\\NotDependsOnTheseNamespaces;
            use Arkitect\\Expression\\ForClasses\\NotHaveDependencyOutsideNamespace;
            use Arkitect\\Expression\\ForClasses\\ResideInOneOfTheseNamespaces;
            use Arkitect\\Rules\\Rule;

            return static function (Config \$config): void {
                \$config->add(ClassSet::fromDir({$source}),
                    {$rules}
                );
            };
            PHP);

        return $file;
    }
}
