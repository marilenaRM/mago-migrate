<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Arkitect;

use MagoMigrate\Arkitect\ArkitectMigrator;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Parity\ArkitectParityChecker;
use MagoMigrate\Parity\ArkitectRunner;
use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;
use PHPUnit\Framework\TestCase;

/**
 * Runs phpArkitect, `mago guard` and the phpArkitect plugin on tests/Fixtures/phparkitect: Mago
 * must report every violation phpArkitect reports, but for the differences the migration lists,
 * and nothing more; every rule marked equivalent must match exactly.
 */
final class FixtureParityTest extends TestCase
{
    private const string WORKSPACE = __DIR__.'/../Fixtures/phparkitect';

    public function testGuardAloneReportsTheDependenciesItSees(): void
    {
        [, $comparisons] = self::parity(plugin: false);

        self::assertSame([8, 4, 1, 0, 0, 0, 0, 0, 0, 0], self::counts($comparisons, 'matched'));
        self::assertSame([
            // A typed constant, docblock types, an instanceof and a catch: guard does not read them.
            1 => [
                'src/Domain/Model/Order.php:0 App\Domain\Model\Order: depends on App\Infra\Db',
                'src/Domain/Model/Order.php:17 App\Domain\Model\Order: depends on App\Infra\Db',
                'src/Domain/Model/Order.php:23 App\Domain\Model\Order: depends on App\Infra\Clock',
                'src/Domain/Model/Order.php:26 App\Domain\Model\Order: depends on App\Infra\Mapping\Column',
                'src/Domain/Model/Order.php:41 App\Domain\Model\Order: depends on App\Infra\DbError',
                'src/Domain/Model/Order.php:43 App\Domain\Model\Order: depends on App\Ui\Widget',
                'src/Domain/Model/Order.php:45 App\Domain\Model\Order: depends on App\Infra\Db',
                'src/Domain/Model/Order.php:48 App\Domain\Model\Order: depends on App\Infra\DbError',
            ],
            // Not guard's: an exclusion inside what is denied, structure, a name.
            4 => [
                'src/Ui/Controller/OrderController.php:13 App\Ui\Controller\OrderController: depends on App\Infra\Db',
                'src/Ui/Controller/OrderController.php:15 App\Ui\Controller\OrderController: depends on App\Infra\Db',
                'src/Ui/Widget.php:12 App\Ui\Widget: depends on App\Infra\Db',
            ],
            5 => ['src/Ui/Controller/HealthCheck.php:0'],
            6 => ['src/Ui/Controller/HealthCheck.php:0', 'src/Ui/Controller/HealthCheck.php:0'],
            7 => ['src/Domain/Model/OrderLine.php:0'],
            8 => ['src/Application/Command/CancelOrder.php:0'],
            9 => ['src/Infra/Repository/InMemoryOrders.php:0'],
            10 => ['src/Application/CancelOrderHandler.php:0'],
        ], self::differences($comparisons, 'sourceOnly'));
        self::assertSame([1 => ['src/Domain/Model/Order.php:47 App\Domain\Model\Order: depends on App\Infra\Db']], self::differences($comparisons, 'magoOnly'));
    }

    public function testThePluginReportsTheRest(): void
    {
        [$migration, $comparisons] = self::parity();

        self::assertSame([16, 4, 1, 3, 1, 2, 1, 1, 1, 1], self::counts($comparisons, 'matched'));
        self::assertSame([], self::differences($comparisons, 'sourceOnly'));
        // phpArkitect does not count a static property read.
        self::assertSame([1 => ['src/Domain/Model/Order.php:47 App\Domain\Model\Order: depends on App\Infra\Db']], self::differences($comparisons, 'magoOnly'));
        foreach ($comparisons as $comparison) {
            self::assertSame(self::messages($comparison->matched), self::messages($comparison->matchedMago));
        }
        foreach ($migration->translations as $position => $translation) {
            if (Status::Equivalent === $translation->status) {
                self::assertTrue($comparisons[$position]->isIdentical(), $translation->sourceRule.' is marked equivalent but differs.');
            }
        }
    }

    public function testAViolationGoesToTheRuleThatTakesTheClass(): void
    {
        [, $comparisons] = self::parity(file: 'phparkitect-alike.php');

        self::assertSame([[], []], [self::differences($comparisons, 'sourceOnly'), self::differences($comparisons, 'magoOnly')]);
        self::assertNotSame(0, self::counts($comparisons, 'matched')[0]);
        self::assertNotSame(0, self::counts($comparisons, 'matched')[1]);
    }

    public function testBothToolsSkipWhatTheBaselineHolds(): void
    {
        [, $comparisons] = self::parity(file: 'baselined/phparkitect.php');

        // Order's four uses of Db, guard's and the plugin's; Pricing's use of Db, which breaks two rules; a name; one of two uses.
        self::assertSame([11, 3, 1, 2, 0, 2, 1, 1, 1, 1], self::counts($comparisons, 'matched'));
        self::assertSame([], self::differences($comparisons, 'sourceOnly'));
        // The static property read of Db, which phpArkitect does not count, goes with Order's baselined uses of Db.
        self::assertSame([], self::differences($comparisons, 'magoOnly'));
    }

    public function testABaselineEntryTakesTheViolationOnItsOwnLine(): void
    {
        $directory = sys_get_temp_dir().'/mago-migrate-arkitect-'.bin2hex(random_bytes(4));
        mkdir($directory);
        try {
            file_put_contents($directory.'/phparkitect.php', '<?php return require '.var_export((string) realpath(self::WORKSPACE.'/phparkitect.php'), true).';');
            // The later of Order's uses of Db the plugin sees, the later of OrderController's two.
            file_put_contents($directory.'/phparkitect-baseline.json', json_encode(['violations' => [
                ['fqcn' => 'App\Domain\Model\Order', 'line' => 45, 'filePath' => 'Domain/Model/Order.php', 'error' => 'depends on App\Infra\Db, but should not depend on these namespaces: App\Infra, App\Ui because the domain stays pure'],
                ['fqcn' => 'App\Ui\Controller\OrderController', 'line' => 15, 'filePath' => 'Ui/Controller/OrderController.php', 'error' => 'depends on App\Infra\Db, but should not depend on these namespaces: App\Infra because the UI goes through the application'],
            ]], \JSON_THROW_ON_ERROR));
            [, $comparisons] = self::parity(file: $directory.'/phparkitect.php');
        } finally {
            exec('rm -rf '.escapeshellarg($directory));
        }

        self::assertSame([], self::differences($comparisons, 'sourceOnly'));
        self::assertSame([1 => ['src/Domain/Model/Order.php:47 App\Domain\Model\Order: depends on App\Infra\Db']], self::differences($comparisons, 'magoOnly'));
        self::assertSame([15, 4, 1, 2, 1, 2, 1, 1, 1, 1], self::counts($comparisons, 'matched'));
    }

    /**
     * @return array{Migration, list<Comparison>}
     */
    private static function parity(bool $plugin = true, string $file = 'phparkitect.php'): array
    {
        $config = (string) realpath(str_starts_with($file, '/') ? $file : self::WORKSPACE.'/'.$file);
        $bin = (string) realpath(__DIR__.'/../../vendor/bin').'/';
        $migration = (new ArkitectMigrator())->migrate($config, $plugin ? (string) realpath(__DIR__.'/../../bin/phparkitect-extension') : null, $config);

        return [$migration, (new ArkitectParityChecker(new ArkitectRunner($bin.'phparkitect'), new MagoRunner($bin.'mago')))->check($migration, $config)];
    }

    /**
     * @param list<Comparison> $comparisons
     *
     * @return list<int>
     */
    private static function counts(array $comparisons, string $side): array
    {
        return array_map(static fn (Comparison $comparison): int => \count(match ($side) {
            'matched' => $comparison->matched,
            'sourceOnly' => $comparison->sourceOnly,
            default => $comparison->magoOnly,
        }), $comparisons);
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    private static function messages(array $findings): array
    {
        $messages = array_map(static fn (Finding $finding): string => $finding->message, $findings);
        sort($messages);

        return $messages;
    }

    /**
     * @param list<Comparison> $comparisons
     *
     * @return array<int, list<string>> the findings on one side only, by rule number: place, class and dependency
     */
    private static function differences(array $comparisons, string $side): array
    {
        $root = (string) realpath(self::WORKSPACE).'/';
        $differences = [];
        foreach ($comparisons as $position => $comparison) {
            $findings = 'sourceOnly' === $side ? $comparison->sourceOnly : $comparison->magoOnly;
            foreach ($findings as $finding) {
                $place = str_replace($root, '', $finding->location());
                // Dependency findings keep the class and the dependency; the rest, the place.
                $differences[$position + 1][] = 1 === preg_match('/^(\S+: depends on \S+?),/', $finding->message, $matches) ? $place.' '.$matches[1] : $place;
            }
            if (isset($differences[$position + 1])) {
                sort($differences[$position + 1]);
            }
        }

        return $differences;
    }
}
