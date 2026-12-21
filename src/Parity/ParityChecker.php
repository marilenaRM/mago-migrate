<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Translation;

/**
 * Runs the source tool and Mago with the migrated configuration on the same files and
 * compares what each reports, rule by rule.
 */
final readonly class ParityChecker
{
    public function __construct(
        private PhpmdRunner $phpmd,
        private MagoRunner $mago,
        private ConfigWriter $writer = new ConfigWriter(),
    ) {
    }

    /**
     * @param list<string> $paths relative to $workspace
     *
     * @return list<Comparison> one per group of rules sharing their Mago codes; source rules Mago lacks come last, with no codes
     */
    public function check(Migration $migration, string $ruleset, string $workspace, array $paths): array
    {
        $base = tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $config = $base.'.toml';
        $migration = $migration->withPaths($paths);
        file_put_contents($config, $this->writer->write($migration));

        try {
            $report = $this->phpmd->run($ruleset, $paths, $workspace);
            $magoFindings = $this->mago->run($config, $workspace, array_keys($migration->lintRules()), $this->analyzerCodes($migration), $migration->extensionCodes());
        } finally {
            @unlink($config);
            @unlink($base);
        }

        // Both runners give real paths.
        $processed = static fn (Finding $finding): bool => !\in_array($finding->file, $report->unprocessed, true);
        $sourceFindings = array_values(array_filter($report->findings, $processed));
        $magoFindings = array_values(array_filter($magoFindings, $processed));

        $comparisons = [];
        foreach ($this->groups($migration) as [$sourceRules, $magoCodes]) {
            $comparisons[] = Comparison::of($sourceRules, $magoCodes, $sourceFindings, $magoFindings);
        }

        return $comparisons;
    }

    /**
     * @return list<string>
     */
    private function analyzerCodes(Migration $migration): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (Translation $translation): array => $translation->analyzerCodes, $migration->translations))));
    }

    /**
     * @return list<array{list<string>, list<string>}>
     */
    private function groups(Migration $migration): array
    {
        $groups = [];
        $missing = [];
        foreach ($migration->translations as $translation) {
            $codes = $translation->magoCodes();
            if ([] === $codes) {
                $missing[] = [[$translation->sourceRule], []];

                continue;
            }

            $key = implode(',', $codes);
            $groups[$key] ??= [[], $codes];
            $groups[$key][0][] = $translation->sourceRule;
        }

        return [...array_values($groups), ...$missing];
    }
}
