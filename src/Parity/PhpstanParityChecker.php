<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Phpstan\PhpstanMigrator;

/**
 * Runs PHPStan on the rules mago-phpstan-bridge runs, and Mago with the migrated configuration,
 * and compares their findings by file, line, identifier and message, identifier by identifier.
 * PHPStan runs the project's configuration with the bridge's parity.neon, which keeps only the
 * bridged rules.
 */
final readonly class PhpstanParityChecker
{
    /** Reported by the bridge when it could not give a rule what it needs; never a PHPStan finding. */
    public const string UNSUPPORTED = 'MagoBridgeUnsupported';

    public function __construct(
        private PhpstanRunner $phpstan,
        private MagoRunner $mago,
        private ConfigWriter $writer = new ConfigWriter(),
    ) {
    }

    /**
     * @param string $config the PHPStan configuration, absolute
     * @param string $bridge the bridge's directory, holding parity.neon and parity-autoload.php
     *
     * @return list<Comparison> one per identifier, then the bridge's unsupported warnings if any
     */
    public function check(Migration $migration, string $config, string $bridge, string $workspace): array
    {
        $base = tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $neon = $base.'.neon';
        $toml = $base.'.toml';
        file_put_contents($neon, \sprintf("includes:\n    - %s\n    - %s\n", self::neonString($config), self::neonString($bridge.'/parity.neon')));
        file_put_contents($toml, $this->writer->write($migration));

        try {
            // The bridge's classes, for parity.neon's registry, when the project does not depend on the bridge.
            $phpstan = $this->phpstan->run($neon, $workspace, $bridge.'/parity-autoload.php');
            $mago = $this->mago->analyze($toml, $workspace, PhpstanMigrator::CODE_PREFIX);
        } finally {
            @unlink($neon);
            @unlink($toml);
            @unlink($base);
        }

        $unsupported = array_values(array_filter($mago, static fn (Finding $finding): bool => self::UNSUPPORTED === $finding->check));
        $mago = array_values(array_filter($mago, static fn (Finding $finding): bool => self::UNSUPPORTED !== $finding->check));

        $identifiers = array_values(array_unique([...array_map(static fn (Finding $finding): string => $finding->check, $phpstan), ...array_map(static fn (Finding $finding): string => $finding->check, $mago)]));
        sort($identifiers);

        $comparisons = [];
        foreach ($identifiers as $identifier) {
            $comparisons[] = self::compare($identifier, $phpstan, $mago);
        }
        if ([] !== $unsupported) {
            $comparisons[] = new Comparison([self::UNSUPPORTED], [PhpstanMigrator::CODE_PREFIX.self::UNSUPPORTED], [], [], $unsupported);
        }

        return $comparisons;
    }

    /**
     * Same file, line and message: a finding PHPStan words differently is a different finding.
     *
     * @param list<Finding> $phpstan
     * @param list<Finding> $mago
     */
    private static function compare(string $identifier, array $phpstan, array $mago): Comparison
    {
        $key = static fn (Finding $finding): string => $finding->location().' '.$finding->message;
        $remaining = [];
        foreach ($mago as $finding) {
            if ($identifier === $finding->check) {
                $remaining[$key($finding)][] = $finding;
            }
        }

        $matched = [];
        $matchedMago = [];
        $phpstanOnly = [];
        foreach ($phpstan as $finding) {
            if ($identifier !== $finding->check) {
                continue;
            }
            $other = [] !== ($remaining[$key($finding)] ?? []) ? array_shift($remaining[$key($finding)]) : null;
            if (null === $other) {
                $phpstanOnly[] = $finding;
            } else {
                $matched[] = $finding;
                $matchedMago[] = $other;
            }
        }

        return new Comparison([$identifier], [PhpstanMigrator::CODE_PREFIX.$identifier], $matched, $phpstanOnly, array_merge(...array_values($remaining)), $matchedMago);
    }

    private static function neonString(string $value): string
    {
        return "'".str_replace("'", "''", $value)."'";
    }
}
