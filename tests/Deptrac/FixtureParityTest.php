<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Deptrac;

use MagoMigrate\Deptrac\DeptracMigrator;
use MagoMigrate\Deptrac\Paths;
use MagoMigrate\Extension\DeptracExtension;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\DeptracParityChecker;
use MagoMigrate\Parity\DeptracRunner;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;
use PHPUnit\Framework\TestCase;

/**
 * Runs Deptrac, `mago guard` and the Deptrac plugin on tests/Fixtures/deptrac: Mago must report
 * every violation Deptrac reports, but for the differences the migration lists, and nothing more.
 */
final class FixtureParityTest extends TestCase
{
    private const string WORKSPACE = __DIR__.'/../Fixtures/deptrac';

    public function testGuardAloneReportsWhatDeptracReportsButTheListedDifferences(): void
    {
        $comparisons = self::comparisons('deptrac.yaml', plugin: false);

        self::assertSame([2, 0, 5, 0, 1, 0, 0], array_map(static fn (Comparison $comparison): int => \count($comparison->matched), array_values($comparisons)));
        self::assertSame([
            // Layer Legacy has an extends collector, which Mago cannot select.
            'Layer Domain' => ['src/Legacy/Old.php:12 App\Domain\Model'],
            'Layer Infra' => [
                // Layer Adapters has an implements collector.
                'src/Adapters/CachedAdapter.php:11 App\Infra\Db',
                'src/Adapters/FileAdapter.php:10 App\Infra\Db',
                // Docblock types and an instanceof.
                'src/Domain/Model.php:11 App\Infra\Db',
                'src/Domain/Model.php:19 App\Infra\Db',
                'src/Domain/Policy.php:13 App\Infra\Db',
                'src/Domain/Policy.php:23 App\Infra\Db',
                'src/Domain/Policy.php:23 App\Infra\DbError',
                'src/Domain/Policy.php:27 App\Infra\Db',
                // A catch.
                'src/Domain/Policy.php:28 App\Infra\DbError',
                'src/Legacy/Old.php:10 App\Infra\Db',
                'src/Legacy/Old.php:12 App\Infra\Db',
                // App\Ui holds Widget, of layer Ui, and Helpers, of none: Mago cannot select Widget as a depender.
                'src/Ui/Widget.php:7 App\Infra\Db',
            ],
            // Panel is private to layer Ui, which Infra may use.
            'Layer Ui' => ['src/Infra/Db.php:19 App\UiInternal\Panel'],
        ], self::differences($comparisons, 'sourceOnly'));
        // Deptrac's skip_violations go to a guard baseline.
        self::assertSame([], self::differences($comparisons, 'magoOnly'));
    }

    public function testThePluginReportsTheRest(): void
    {
        $comparisons = self::comparisons('deptrac.yaml');

        self::assertSame([3, 0, 17, 1, 1, 0, 0], array_map(static fn (Comparison $comparison): int => \count($comparison->matched), array_values($comparisons)));
        self::assertSame([], self::differences($comparisons, 'sourceOnly'));
        self::assertSame([], self::differences($comparisons, 'magoOnly'));
        // The parity pairs findings by place: the plugin's classes must be Deptrac's too.
        foreach ($comparisons as $comparison) {
            self::assertSame(self::messages($comparison->matched), self::messages($comparison->matchedMago));
        }
    }

    public function testAllowListsLeaveCodeOutsideTheLayersAlone(): void
    {
        $migration = (new DeptracMigrator())->migrate(self::WORKSPACE.'/deptrac-allowlist.yaml');
        foreach ($migration->guardRestrictions() as $restriction) {
            self::assertArrayHasKey('allow-from', $restriction);
        }

        $comparisons = self::comparisons('deptrac-allowlist.yaml');

        self::assertSame([0, 5, 1, 19, 1, 0, 2, 0, 2], array_map(static fn (Comparison $comparison): int => \count($comparison->matched), array_values($comparisons)));
        // CachedAdapter, of layer Adapters, inherits CachedPort's dependency on Port: Deptrac reports it again, on CachedPort's line.
        self::assertSame(['Layer Port' => ['src/Port/CachedPort.php:5 App\Port\Port']], self::differences($comparisons, 'sourceOnly'));
        // The service configuration and the bootstrap file use App\Infra\Db outside any class, outside any layer.
        self::assertSame([], self::differences($comparisons, 'magoOnly'));
    }

    public function testExplainsWhatItCannotTranslate(): void
    {
        $migration = (new DeptracMigrator())->migrate(self::WORKSPACE.'/deptrac.yaml', null);
        $translations = self::translations($migration);

        self::assertSame(Status::Missing, $translations['Layer Legacy']->status);
        self::assertSame(['Mago cannot select classes by these collectors: extends.'], $translations['Layer Legacy']->notes);
        self::assertContains('Layer Legacy is not translated: its uses of this layer are not checked.', $translations['Layer Infra']->notes);
        self::assertContains('Mago tells dependers apart by namespace only: the 2 of 3 classes of App\Ui in the layer are not checked as dependers.', $translations['Layer Ui']->notes);
        self::assertContains('Resolved against the classes found today: run the migration again when new namespaces join the layer.', $translations['Layer Infra']->notes);
        self::assertSame(['skip_violations, for 1 class: Mago has no exception per class; `mago-migrate deptrac --output=mago.toml` records them in a guard baseline'], $migration->unsupported);
        self::assertSame(['src/Tests/**'], $migration->excludes);
        self::assertSame(['src'], $migration->paths);
    }

    public function testExplainsWhatThePluginChecks(): void
    {
        $migration = (new DeptracMigrator())->migrate(self::WORKSPACE.'/deptrac.yaml');
        $translations = self::translations($migration);

        self::assertSame(Status::Approximate, $translations['Layer Legacy']->status);
        self::assertSame(['Its collectors (extends) read the inheritance: the plugin checks it, under `mago analyze`.'], $translations['Layer Legacy']->notes);
        self::assertContains('Layer Legacy is selected by its inheritance: the plugin checks its uses of this layer, under `mago analyze`.', $translations['Layer Infra']->notes);
        self::assertContains('Mago tells dependers apart by namespace only: the 2 of 3 classes of App\Ui in the layer are checked as dependers by the plugin, under `mago analyze`.', $translations['Layer Ui']->notes);
        self::assertContains('Guard reads a private collector as a public one; the plugin reports the other layers\' uses of its classes, under `mago analyze`.', $translations['Layer Ui']->notes);
        self::assertSame(DeptracMigrator::PLUGIN_NOTES[0], $migration->differences[0]);
        $environment = $migration->extensionHosts[DeptracMigrator::EXTENSION_HOST]['environment'][DeptracExtension::VARIABLE];
        self::assertSame(['config' => 'deptrac.yaml', 'unguarded' => ['App\Ui\Generic', 'App\Ui\Widget'], 'untranslated' => ['Legacy', 'Adapters']], json_decode($environment, true));
    }

    public function testRecordsTheSkippedViolationsInABaseline(): void
    {
        $output = (string) tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $baseline = $output.'.baseline.toml';
        try {
            exec(\sprintf('php %s deptrac %s --output=%s --baseline=%s 2>&1', escapeshellarg(__DIR__.'/../../bin/mago-migrate'), escapeshellarg(self::WORKSPACE.'/deptrac.yaml'), escapeshellarg($output), escapeshellarg($baseline)), $lines, $status);
            self::assertSame(0, $status, implode("\n", $lines));

            self::assertSame(<<<'TOML'
                variant = "loose"

                [[issues]]
                file = "src/Infra/Db.php"
                code = "disallowed-instantiation"
                message = "Illegal dependency on `Acme\\Lib\\Client`"
                count = 1

                [[issues]]
                file = "src/Infra/Db.php"
                code = "disallowed-return-type"
                message = "Illegal dependency on `Acme\\Lib\\Client`"
                count = 1

                [[issues]]
                file = "src/Infra/Db.php"
                code = "disallowed-use"
                message = "Illegal dependency on `Acme\\Lib\\Client`"
                count = 1

                TOML, file_get_contents($baseline));
            self::assertStringContainsString('baseline = "'.Paths::relative((string) realpath(self::WORKSPACE), (string) realpath($baseline)).'"', (string) file_get_contents($output));
        } finally {
            @unlink($output);
            @unlink($baseline);
        }
    }

    public function testTheBaselineSkipsFilesOutsideTheConfigurationsDirectory(): void
    {
        // config/deptrac.yaml reads ../src: Mago names those files by their absolute path, in the baseline too.
        $comparisons = self::comparisons('config/deptrac.yaml', plugin: false);

        self::assertSame([1, 2, 1], array_map(static fn (Comparison $comparison): int => \count($comparison->matched), array_values($comparisons)));
        self::assertSame([], self::differences($comparisons, 'sourceOnly'));
        self::assertSame([], self::differences($comparisons, 'magoOnly'));
    }

    public function testEveryApproximateLayerExplainsItself(): void
    {
        foreach (['deptrac.yaml', 'deptrac-allowlist.yaml'] as $file) {
            foreach ((new DeptracMigrator())->migrate(self::WORKSPACE.'/'.$file)->translations as $translation) {
                self::assertNotSame([], $translation->notes, $translation->sourceRule.' says nothing.');
            }
        }
    }

    /**
     * @return array<string, Comparison> by layer
     */
    private static function comparisons(string $file, bool $plugin = true): array
    {
        $config = (string) realpath(self::WORKSPACE.'/'.$file);
        $bin = (string) realpath(__DIR__.'/../../vendor/bin').'/';
        $migration = (new DeptracMigrator())->migrate($config, $plugin ? (string) realpath(__DIR__.'/../../bin/deptrac-extension') : null, $config);
        $comparisons = [];
        foreach ((new DeptracParityChecker(new DeptracRunner($bin.'deptrac'), new MagoRunner($bin.'mago')))->check($migration, $config) as $comparison) {
            $comparisons[$comparison->sourceRules[0]] = $comparison;
        }

        return $comparisons;
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    private static function messages(array $findings): array
    {
        $messages = array_map(static fn (Finding $finding): string => $finding->location().' '.$finding->message, $findings);
        sort($messages);

        return $messages;
    }

    /**
     * @param array<string, Comparison> $comparisons
     *
     * @return array<string, list<string>> the findings on one side only, by layer
     */
    private static function differences(array $comparisons, string $side): array
    {
        $workspace = (string) realpath(self::WORKSPACE).'/';
        $differences = [];
        foreach ($comparisons as $layer => $comparison) {
            $findings = array_map(static fn (Finding $finding): string => str_replace($workspace, '', $finding->location()).' '.$finding->message, 'sourceOnly' === $side ? $comparison->sourceOnly : $comparison->magoOnly);
            sort($findings);
            if ([] !== $findings) {
                $differences[$layer] = $findings;
            }
        }

        return $differences;
    }

    /**
     * @return array<string, Translation>
     */
    private static function translations(Migration $migration): array
    {
        $translations = [];
        foreach ($migration->translations as $translation) {
            $translations[$translation->sourceRule] = $translation;
        }

        return $translations;
    }
}
