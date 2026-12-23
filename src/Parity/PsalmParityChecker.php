<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Psalm\IssueMapping;

/**
 * Runs Psalm with the project's configuration, and `mago analyze` and `mago lint` with the migrated
 * one, then matches Psalm's errors to Mago's issues through IssueMapping.
 */
final readonly class PsalmParityChecker
{
    public function __construct(
        private PsalmRunner $psalm,
        private MagoRunner $mago,
        private ConfigWriter $writer = new ConfigWriter(),
    ) {
    }

    /**
     * @param string $config    the psalm.xml, absolute
     * @param string $workspace absolute: what the migration's paths are relative to
     *
     * @return list<Comparison> one per issue Psalm reports, then one per Mago code with issues no Psalm error matches
     */
    public function check(Migration $migration, string $config, string $workspace): array
    {
        $base = tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $toml = $base.'.toml';
        file_put_contents($toml, $this->writer->write($migration));

        try {
            $mago = $this->mago->analyzeIssues($toml, $workspace, null);
            // Only the rules migrated: the linter's own defaults stay on in the mago.toml.
            foreach ($this->mago->run($toml, $workspace, array_keys($migration->lintRules()), []) as $finding) {
                $file = str_starts_with($finding->file, '/') ? $finding->file : $workspace.'/'.$finding->file;
                $mago[] = new Finding(realpath($file) ?: $file, $finding->line, $finding->check, $finding->message, $finding->endLine);
            }
            $psalm = $this->psalm->run($config, $workspace);
        } finally {
            @unlink($toml);
            @unlink($base);
        }

        return self::compare($psalm, $mago);
    }

    /**
     * @param list<Finding> $psalm
     * @param list<Finding> $mago
     *
     * @return list<Comparison>
     */
    public static function compare(array $psalm, array $mago): array
    {
        $codes = [];
        foreach ($psalm as $finding) {
            $codes[$finding->check] ??= IssueMapping::reportedAs($finding->check);
        }

        return (new CodeMatcher(true, self::subject(...)))->compare($psalm, $mago, $codes);
    }

    /**
     * Psalm reports a wrong return type on the declaration too, Mago on the `return` only; a missing
     * constructor on the property, Mago on the class. Both name the method or the class.
     */
    private static function subject(Finding $finding): ?string
    {
        $patterns = [
            // Psalm
            '/^The declared return type .* for ([\w\\\\]+::\w+)/',
            '/^The inherited return type .* return type for ([\w\\\\]+::\w+)/',
            '/^([\w\\\\]+) has an uninitialized property/',
            // Mago
            '/^Invalid return type for function `([^`]+)`/',
            '/^Returned type .* for function `([^`]+)`/',
            '/^Could not infer a precise return type for function `([^`]+)`/',
            '/^Return type .* of `([^`(]+)\(\)` is incompatible/',
            '/^Class `([^`]+)` has typed properties without default values/',
        ];
        foreach ($patterns as $pattern) {
            if (1 === preg_match($pattern, $finding->message, $matches)) {
                return strtolower($matches[1]);
            }
        }

        return null;
    }
}
