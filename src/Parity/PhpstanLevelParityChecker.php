<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Phpstan\LevelMapping;
use MagoMigrate\Phpstan\Parameters;
use MagoMigrate\Phpstan\PhpstanMigrator;

/**
 * Runs PHPStan with the project's configuration, and `mago analyze` with the migrated one and
 * no extension but those taking over a phpstan/* one, then matches PHPStan's errors to Mago's issues through LevelMapping.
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
        // The bridge's rules are compared on their own.
        $hosts = array_diff_key($migration->extensionHosts, [PhpstanMigrator::EXTENSION_HOST => true]);
        file_put_contents($toml, $this->writer->write($migration->withExtensionHosts($hosts)));

        try {
            $phpstan = $this->phpstan->run($config, $workspace);
            $mago = $this->mago->analyzeIssues($toml, $workspace, null, [] === $hosts ? ['--no-extensions'] : []);
            $lintRules = array_keys($migration->lintRules() + array_filter($migration->lintDefaults, static fn (array $options): bool => true === ($options['enabled'] ?? null)));
            if ([] !== $lintRules) {
                $mago = [...$mago, ...$this->mago->lintIssues($toml, $workspace, $lintRules)];
            }
        } finally {
            @unlink($toml);
            @unlink($base);
        }

        $phpstan = array_values(array_filter($phpstan, static fn (Finding $finding): bool => !\in_array($finding->check, $excluded, true)));

        return $this->compare($phpstan, $mago, $parameters, array_keys(array_intersect_key(PhpstanMigrator::COUNTERPARTS, $hosts)));
    }

    /**
     * @param list<Finding> $phpstan
     * @param list<Finding> $mago
     * @param list<key-of<PhpstanMigrator::COUNTERPARTS>> $counterparts the Mago extensions that ran
     *
     * @return list<Comparison>
     */
    public function compare(array $phpstan, array $mago, Parameters $parameters, array $counterparts = []): array
    {
        $level = $parameters->level ?? LevelMapping::MAX;
        $codes = [];
        foreach ($phpstan as $finding) {
            $codes[$finding->check] ??= [
                ...$this->mapping->codesFor($finding->check, $level, $parameters->flags, $parameters->treatPhpDocTypesAsCertain),
                ...PhpstanMigrator::counterpartCodes($finding->check, $counterparts),
                ...array_merge(...array_map(static fn (string $name): array => PhpstanMigrator::COUNTERPARTS[$name]::lintRulesFor($finding->check), $counterparts)),
            ];
        }

        $subject = static function (Finding $finding) use ($counterparts): ?string {
            foreach ($counterparts as $name) {
                $subject = PhpstanMigrator::COUNTERPARTS[$name]::subject($finding);
                if (null !== $subject) {
                    return $subject;
                }
            }

            return null;
        };

        return (new CodeMatcher(subject: $subject))->compare($phpstan, $mago, $codes);
    }
}
