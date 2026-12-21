<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Deptrac;

use MagoMigrate\Deptrac\DeptracMigrator;
use MagoMigrate\Deptrac\Paths;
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
 * Runs Deptrac and `mago guard` on tests/Fixtures/deptrac: Mago must report every violation
 * Deptrac reports, but for the differences the migration lists, and nothing more.
 */
final class FixtureParityTest extends TestCase
{
    private const string WORKSPACE = __DIR__.'/../Fixtures/deptrac';

    public function testReportsWhatDeptracReportsButTheListedDifferences(): void
    {
        $comparisons = self::comparisons('deptrac.yaml');

        self::assertSame([2, 0, 5, 0, 1, 0], array_map(static fn (Comparison $comparison): int => \count($comparison->matched), array_values($comparisons)));
        self::assertSame([
            // Layer Legacy has an extends collector, which Mago cannot select.
            'Layer Domain' => ['src/Legacy/Old.php:12 App\Domain\Model'],
            'Layer Infra' => [
                // A docblock type and an instanceof.
                'src/Domain/Model.php:11 App\Infra\Db',
                'src/Domain/Model.php:19 App\Infra\Db',
                'src/Legacy/Old.php:10 App\Infra\Db',
                'src/Legacy/Old.php:12 App\Infra\Db',
                // App\Ui holds Widget, of layer Ui, and Helpers, of none: Mago cannot select Widget as a depender.
                'src/Ui/Widget.php:7 App\Infra\Db',
            ],
        ], self::differences($comparisons, 'sourceOnly'));
        // Deptrac's skip_violations go to a guard baseline.
        self::assertSame([], self::differences($comparisons, 'magoOnly'));
    }

    public function testAllowListsLeaveCodeOutsideTheLayersAlone(): void
    {
        $migration = (new DeptracMigrator())->migrate(self::WORKSPACE.'/deptrac-allowlist.yaml');
        foreach ($migration->guardRestrictions() as $restriction) {
            self::assertArrayHasKey('allow-from', $restriction);
        }

        $comparisons = self::comparisons('deptrac-allowlist.yaml');

        self::assertSame([0, 5, 1, 10, 0, 0, 2], array_map(static fn (Comparison $comparison): int => \count($comparison->matched), array_values($comparisons)));
        self::assertSame(['Layer Infra' => ['src/Domain/Model.php:11 App\Infra\Db', 'src/Domain/Model.php:19 App\Infra\Db']], self::differences($comparisons, 'sourceOnly'));
        // The service configuration and the bootstrap file use App\Infra\Db outside any class, outside any layer.
        self::assertSame([], self::differences($comparisons, 'magoOnly'));
    }

    public function testExplainsWhatItCannotTranslate(): void
    {
        $migration = (new DeptracMigrator())->migrate(self::WORKSPACE.'/deptrac.yaml');
        $translations = self::translations($migration);

        self::assertSame(Status::Missing, $translations['Layer Legacy']->status);
        self::assertSame(['Mago cannot select classes by these collectors: extends.'], $translations['Layer Legacy']->notes);
        self::assertContains('Layer Legacy is not translated: its uses of this layer are not checked.', $translations['Layer Infra']->notes);
        self::assertContains('Mago tells dependers apart by namespace only: the 1 of 2 classes of App\Ui in the layer are not checked as dependers.', $translations['Layer Ui']->notes);
        self::assertContains('Resolved against the classes found today: run the migration again when new namespaces join the layer.', $translations['Layer Infra']->notes);
        self::assertSame(['skip_violations, for 1 class: Mago has no exception per class; `mago-migrate deptrac --output=mago.toml` records them in a guard baseline'], $migration->unsupported);
        self::assertSame(['src/Tests/**'], $migration->excludes);
        self::assertSame(['src'], $migration->paths);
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
    private static function comparisons(string $file): array
    {
        $config = (string) realpath(self::WORKSPACE.'/'.$file);
        $bin = __DIR__.'/../../vendor/bin/';
        $migration = (new DeptracMigrator())->migrate($config);
        $comparisons = [];
        foreach ((new DeptracParityChecker(new DeptracRunner($bin.'deptrac'), new MagoRunner($bin.'mago')))->check($migration, $config) as $comparison) {
            $comparisons[$comparison->sourceRules[0]] = $comparison;
        }

        return $comparisons;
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
