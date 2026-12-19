<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpmd;

use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\ParityChecker;
use MagoMigrate\Parity\PhpmdRunner;
use MagoMigrate\Phpmd\PhpmdMigrator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs PHPMD and Mago on tests/Fixtures/phpmd: every rule the mapping calls equivalent
 * must report exactly what PHPMD reports, and at least once.
 */
final class FixtureParityTest extends TestCase
{
    private const string WORKSPACE = __DIR__.'/../Fixtures/phpmd';

    private const string EXTENSION = __DIR__.'/../../bin/phpmd-extension';

    /** @var array<string, Comparison>|null */
    private static ?array $comparisons = null;

    /** @var array<string, Translation> */
    private static array $translations = [];

    /**
     * @return iterable<string, array{string}>
     */
    public static function equivalentRules(): iterable
    {
        foreach ((new PhpmdMigrator())->migrate(self::WORKSPACE.'/ruleset.xml', extension: self::EXTENSION)->withStatus(Status::Equivalent) as $translation) {
            yield $translation->sourceRule => [$translation->sourceRule];
        }
    }

    #[DataProvider('equivalentRules')]
    public function testEquivalentRuleReportsWhatPhpmdReports(string $rule): void
    {
        $comparison = self::comparisons()[$rule];

        self::assertSame([$rule], $comparison->sourceRules, 'An equivalent rule must not share its Mago check.');
        self::assertNotSame([], $comparison->matched, 'The fixtures have no case for this rule.');
        self::assertSame([], array_map(static fn ($finding) => $finding->location().' '.$finding->message, $comparison->sourceOnly), 'Only PHPMD reports these.');
        self::assertSame([], array_map(static fn ($finding) => $finding->location().' '.$finding->message, $comparison->magoOnly), 'Only Mago reports these.');
    }

    public function testEveryApproximateRuleExplainsItself(): void
    {
        self::comparisons();

        foreach (self::$translations as $translation) {
            if (Status::Approximate === $translation->status) {
                self::assertNotSame([], $translation->notes, $translation->sourceRule.' is approximate without saying why.');
            }
        }
    }

    /**
     * @return array<string, Comparison> by source rule
     */
    private static function comparisons(): array
    {
        if (null !== self::$comparisons) {
            return self::$comparisons;
        }

        $ruleset = (string) realpath(self::WORKSPACE.'/ruleset.xml');
        $migration = (new PhpmdMigrator())->migrate($ruleset, extension: self::EXTENSION);
        $bin = __DIR__.'/../../vendor/bin/';
        $checker = new ParityChecker(new PhpmdRunner($bin.'phpmd'), new MagoRunner($bin.'mago'));

        self::$comparisons = [];
        foreach ($checker->check($migration, $ruleset, (string) realpath(self::WORKSPACE), ['src']) as $comparison) {
            foreach ($comparison->sourceRules as $rule) {
                self::$comparisons[$rule] = $comparison;
            }
        }
        foreach ($migration->translations as $translation) {
            self::$translations[$translation->sourceRule] = $translation;
        }

        return self::$comparisons;
    }
}
