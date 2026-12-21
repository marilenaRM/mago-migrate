<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Phpstan\LevelMapping;
use MagoMigrate\Phpstan\Parameters;

/**
 * Runs PHPStan with the project's configuration, and `mago analyze` with the migrated one and
 * no extension, then matches PHPStan's errors to Mago's issues through LevelMapping: same file,
 * then same line or a Mago issue whose node spans the line, and a code the identifier maps to.
 * A Mago issue matches one PHPStan error at most.
 */
final readonly class PhpstanLevelParityChecker
{
    public function __construct(
        private PhpstanRunner $phpstan,
        private MagoRunner $mago,
        private LevelMapping $mapping = new LevelMapping(),
        private ConfigWriter $writer = new ConfigWriter(),
    ) {
    }

    /**
     * @param string       $config   the PHPStan configuration, absolute
     * @param list<string> $excluded identifiers left out: those of the rules the bridge runs, compared on their own
     *
     * @return list<Comparison> one per identifier PHPStan reports, then one per Mago code with issues no PHPStan error matches
     */
    public function check(Migration $migration, Parameters $parameters, string $config, string $workspace, array $excluded = []): array
    {
        $base = tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $toml = $base.'.toml';
        file_put_contents($toml, $this->writer->write($migration));

        try {
            $phpstan = $this->phpstan->run($config, $workspace);
            $mago = $this->mago->analyzeIssues($toml, $workspace, null, ['--no-extensions']);
        } finally {
            @unlink($toml);
            @unlink($base);
        }

        $phpstan = array_values(array_filter($phpstan, static fn (Finding $finding): bool => !\in_array($finding->check, $excluded, true)));

        return $this->compare($phpstan, $mago, $parameters);
    }

    /**
     * @param list<Finding> $phpstan
     * @param list<Finding> $mago
     *
     * @return list<Comparison>
     */
    public function compare(array $phpstan, array $mago, Parameters $parameters): array
    {
        $level = $parameters->level ?? LevelMapping::MAX;
        $codes = [];
        foreach ($phpstan as $finding) {
            $codes[$finding->check] ??= $this->mapping->codesFor($finding->check, $level, $parameters->flags, $parameters->treatPhpDocTypesAsCertain);
        }

        // Same line first, for every error, then nodes spanning the line: an error must not take, through
        // a multi-line node, the issue another error has on its own line.
        $pairs = [];
        $taken = [];
        foreach ([true, false] as $sameLine) {
            foreach ($phpstan as $index => $finding) {
                if (isset($pairs[$index])) {
                    continue;
                }
                foreach ($mago as $candidate => $issue) {
                    if (!isset($taken[$candidate]) && \in_array($issue->check, $codes[$finding->check], true)
                        && ($sameLine ? $finding->location() === $issue->location() : $issue->covers($finding))) {
                        $pairs[$index] = $candidate;
                        $taken[$candidate] = true;

                        break;
                    }
                }
            }
        }

        /** @var array<string, array{matched: list<Finding>, matchedMago: list<Finding>, only: list<Finding>}> $byIdentifier */
        $byIdentifier = [];
        foreach ($phpstan as $index => $finding) {
            $byIdentifier[$finding->check] ??= ['matched' => [], 'matchedMago' => [], 'only' => []];
            if (isset($pairs[$index])) {
                $byIdentifier[$finding->check]['matched'][] = $finding;
                $byIdentifier[$finding->check]['matchedMago'][] = $mago[$pairs[$index]];
            } else {
                $byIdentifier[$finding->check]['only'][] = $finding;
            }
        }
        ksort($byIdentifier);

        $comparisons = [];
        foreach ($byIdentifier as $identifier => $group) {
            $comparisons[] = new Comparison([$identifier], $codes[$identifier], $group['matched'], $group['only'], [], $group['matchedMago']);
        }

        $magoOnly = [];
        foreach ($mago as $candidate => $issue) {
            if (!isset($taken[$candidate])) {
                $magoOnly[$issue->check][] = $issue;
            }
        }
        ksort($magoOnly);
        foreach ($magoOnly as $code => $issues) {
            $comparisons[] = new Comparison([], [$code], [], [], $issues);
        }

        return $comparisons;
    }
}
