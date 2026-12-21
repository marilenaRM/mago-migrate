<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\PhpstanLevelParityChecker;
use MagoMigrate\Parity\PhpstanRunner;
use MagoMigrate\Phpstan\LevelMapping;
use MagoMigrate\Phpstan\Parameters;
use MagoMigrate\Phpstan\PhpstanMigrator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs PHPStan and `mago analyze`, with the migrated configuration, on tests/Fixtures/phpstan-levels
 * at several levels: every identifier the mapping calls equivalent must be reported by Mago exactly
 * where PHPStan reports it, and at least once at level max.
 */
final class LevelFixtureParityTest extends TestCase
{
    private const string WORKSPACE = __DIR__.'/../Fixtures/phpstan-levels';

    /** @var array<int, array{Migration, list<Comparison>}> */
    private static array $runs = [];

    /**
     * @return iterable<string, array{int}>
     */
    public static function levels(): iterable
    {
        foreach ([0, 2, 5, 8, LevelMapping::MAX] as $level) {
            yield 'level '.$level => [$level];
        }
    }

    #[DataProvider('levels')]
    public function testEquivalentIdentifiersReportWhatPhpstanReports(int $level): void
    {
        [$migration, $comparisons] = self::atLevel($level);
        $equivalent = array_filter($migration->translations, static fn (Translation $translation): bool => Status::Equivalent === $translation->status);
        // A Mago code another, approximate, identifier also maps to may hold that identifier's extra issues.
        $explained = array_merge(...array_map(static fn (Translation $translation): array => $translation->analyzerCodes, array_filter($migration->translations, static fn (Translation $translation): bool => Status::Equivalent !== $translation->status)));

        foreach ($equivalent as $translation) {
            foreach ($comparisons as $comparison) {
                if ([$translation->sourceRule] === $comparison->sourceRules) {
                    self::assertSame([], array_map(static fn ($finding): string => basename($finding->location()).' '.$finding->message, $comparison->sourceOnly), $translation->sourceRule.': only PHPStan reports these.');
                }
                if ([] === $comparison->sourceRules && \in_array($comparison->magoCodes[0], $translation->analyzerCodes, true) && !\in_array($comparison->magoCodes[0], $explained, true)) {
                    self::fail(\sprintf('%s: only Mago reports %s', $translation->sourceRule, implode(', ', array_map(static fn ($finding): string => basename($finding->location()).' '.$finding->message, $comparison->magoOnly))));
                }
            }
        }
    }

    public function testEveryEquivalentIdentifierHasACase(): void
    {
        [$migration, $comparisons] = self::atLevel(LevelMapping::MAX);
        $matched = [];
        foreach ($comparisons as $comparison) {
            if ([] !== $comparison->matched) {
                $matched = [...$matched, ...$comparison->sourceRules];
            }
        }

        foreach ($migration->withStatus(Status::Equivalent) as $translation) {
            $covered = array_filter($matched, static fn (string $identifier): bool => LevelMapping::matches($translation->sourceRule, $identifier));
            self::assertNotSame([], $covered, 'The fixtures have no case for '.$translation->sourceRule.'.');
        }
    }

    public function testMagoReportsNothingTheLevelDoesNot(): void
    {
        [, $comparisons] = self::atLevel(2);

        foreach ($comparisons as $comparison) {
            self::assertNotContains('invalid-argument', $comparison->magoCodes, 'Level 2 checks no argument type: the migrated configuration ignores it.');
            self::assertNotContains('missing-parameter-type', $comparison->magoCodes, 'Level 2 checks no missing type hint.');
        }
    }

    /**
     * @return array{Migration, list<Comparison>}
     */
    private static function atLevel(int $level): array
    {
        if (isset(self::$runs[$level])) {
            return self::$runs[$level];
        }

        $root = \dirname(__DIR__, 2);
        $workspace = (string) realpath(self::WORKSPACE);
        $base = (string) tempnam(sys_get_temp_dir(), 'mago-migrate-level-');
        $config = $base.'.neon';
        file_put_contents($config, \sprintf("includes:\n    - '%s/phpstan.neon'\nparameters:\n    level: %d\n", $workspace, $level));

        try {
            $phpstan = new PhpstanRunner($root.'/vendor/bin/phpstan');
            $mago = new MagoRunner($root.'/vendor/bin/mago');
            $parameters = Parameters::read($root.'/vendor/bin/phpstan', $config, $workspace);
            $migration = (new PhpstanMigrator())->migrate($parameters, null, $workspace, null, $config, magoCodes: $mago->analyzerCodes());
            $comparisons = (new PhpstanLevelParityChecker($phpstan, $mago))->check($migration, $parameters, $config, $workspace);
        } finally {
            @unlink($config);
            @unlink($base);
        }

        return self::$runs[$level] = [$migration, $comparisons];
    }
}
