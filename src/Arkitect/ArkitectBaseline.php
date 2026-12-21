<?php

declare(strict_types=1);

namespace MagoMigrate\Arkitect;

use Arkitect\CLI\BaselineFileRepository;
use Arkitect\Rules\Violation;
use Arkitect\Rules\Violations;
use MagoMigrate\Deptrac\Paths;
use MagoMigrate\Extension\ArkitectExtension;
use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;

/**
 * Records a phparkitect-baseline.json: runs `mago guard` with the migrated configuration, keeps
 * the issues whose violations the baseline holds, at their own file and line, in a guard baseline,
 * and gives the plugin the entries left, which it matches as phpArkitect does.
 */
final readonly class ArkitectBaseline
{
    public const string FILE = BaselineFileRepository::DEFAULT_FILENAME;

    public function __construct(
        private MagoRunner $mago,
        private ConfigWriter $writer = new ConfigWriter(),
        private ConfigLoader $loader = new ConfigLoader(),
    ) {
    }

    /**
     * Writes the guard baseline when guard has baselined issues, and returns the migration
     * reading it; the migration as it is when the configuration's directory has no baseline.
     *
     * @param string $workspace the directory Mago runs from, by real path
     * @param string $baseline  where to write the guard baseline
     */
    public function record(Migration $migration, string $file, string $workspace, string $baseline): Migration
    {
        $config = $this->loader->load($file);
        $source = $config->directory().'/'.self::FILE;
        if (!is_file($source)) {
            return $migration;
        }
        $entries = (new BaselineFileRepository())->load($source)->getViolations();

        [$counts, $left] = self::needsGuard($migration) ? $this->guardShare($migration, $config, $workspace, $entries) : [[], array_values(array_filter($entries->toArray(), static fn (mixed $entry): bool => $entry instanceof Violation))];

        $host = $migration->extensionHosts[ArkitectMigrator::EXTENSION_HOST] ?? null;
        if (null !== $host && isset($host['environment'][ArkitectExtension::VARIABLE])) {
            $host['environment'][ArkitectExtension::VARIABLE] = ArkitectExtension::withBaseline($host['environment'][ArkitectExtension::VARIABLE], $left);
            $migration = $migration->withExtensionHosts([ArkitectMigrator::EXTENSION_HOST => $host] + $migration->extensionHosts);
        }
        $unsupported = array_values(array_filter($migration->unsupported, static fn (string $entry): bool => !str_starts_with($entry, self::FILE)));
        $difference = \sprintf('%s: %d of its %d entries are recorded in the guard baseline, the plugin skips the rest. Guard takes an entry on its own line only: generate the baseline again before migrating if lines moved. Mago keeps guard issues by file and counts them, not by class; the `use` statements and static property reads of a baselined dependency are baselined with it.', self::FILE, $entries->count() - \count($left), $entries->count());
        if ([] === $counts) {
            return $migration->withGuardBaseline(null, $unsupported, [$difference]);
        }

        ksort($counts);
        $toml = "variant = \"loose\"\n";
        foreach ($counts as $key => $count) {
            [$path, $code, $message] = explode("\0", $key);
            $toml .= \sprintf("\n[[issues]]\nfile = %s\ncode = %s\nmessage = %s\ncount = %d\n", self::string($path), self::string($code), self::string($message), $count);
        }
        if (false === @file_put_contents($baseline, $toml)) {
            throw new \RuntimeException(\sprintf('Cannot write %s.', $baseline));
        }

        return $migration->withGuardBaseline(Paths::relative($workspace, (string) realpath($baseline)), $unsupported, [$difference]);
    }

    /** Whether recording the baseline runs `mago guard`. */
    public static function needsGuard(Migration $migration): bool
    {
        return [] !== $migration->guardRestrictions() || [] !== $migration->guardRules();
    }

    /**
     * Guard's part of the baseline: the issues whose every violation an entry takes, at the same
     * file and line. Mago's own issues, `use` statements and static property reads, go with the
     * dependency they name in their file.
     *
     * @return array{array<string, int>, list<Violation>} issue counts by file, code and message; the entries left to the plugin
     */
    private function guardShare(Migration $migration, Config $config, string $workspace, Violations $entries): array
    {
        $rules = $config->rules();
        $reader = new GuardViolations($config, new ClassIndex($config->files()), GuardViolations::guarded($migration, $config));
        $issues = $this->issues($migration, $workspace);

        $current = new Violations();
        /** @var array<int, int> $owners the issue of each violation, by object id */
        $owners = [];
        /** @var array<int, int> $expected violations by issue */
        $expected = [];
        /** @var array<int, list<Violation>> $violations by issue */
        $violations = [];
        $extras = [];
        foreach ($issues as $position => $issue) {
            $rule = null === $issue->reason ? null : Rule::indexOf($issue->reason);
            if (null === $rule || !isset($rules[$rule - 1])) {
                continue;
            }
            if (\in_array($issue->check, [GuardViolations::USE_CODE, GuardViolations::STATIC_PROPERTY_CODE], true)) {
                $extras[] = $position;

                continue;
            }
            [, , , $read] = $reader->read($issue, $rules[$rule - 1]);
            foreach ($read as [, $violation]) {
                $violation = self::pinned($violation);
                $current->add($violation);
                $owners[spl_object_id($violation)] = $position;
                $violations[$position][] = $violation;
            }
            $expected[$position] = \count($read);
        }

        // Guard takes an entry at its own place only: one elsewhere in the file may be the plugin's.
        $pinned = new Violations();
        $originals = [];
        foreach ($entries as $entry) {
            $copy = self::pinned($entry);
            $pinned->add($copy);
            $originals[spl_object_id($copy)] = $entry;
        }
        $known = [];
        foreach ($current->matchAgainst($pinned)->known() as $violation) {
            $owner = $owners[spl_object_id($violation)];
            $known[$owner] = ($known[$owner] ?? 0) + 1;
        }

        $baselined = [];
        $accepted = [];
        $taken = new Violations();
        foreach ($expected as $position => $count) {
            // An issue some of whose violations the baseline does not hold stays reported.
            if ($count > 0 && ($known[$position] ?? 0) === $count) {
                $baselined[] = $issues[$position];
                $accepted[self::acceptance($issues[$position])] = true;
                foreach ($violations[$position] as $violation) {
                    $taken->add($violation);
                }
            }
        }
        foreach ($extras as $position) {
            if (isset($accepted[self::acceptance($issues[$position])])) {
                $baselined[] = $issues[$position];
            }
        }
        $left = [];
        foreach ($taken->matchAgainst($pinned)->stale() as $entry) {
            $left[] = $originals[spl_object_id($entry)];
        }

        $counts = [];
        foreach ($baselined as $issue) {
            // Mago names a file outside its workspace by its absolute path.
            $file = str_starts_with($issue->file, rtrim($workspace, '/').'/') ? Paths::relative($workspace, $issue->file) : $issue->file;
            $key = $file."\0".$issue->check."\0".$issue->message;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return [$counts, $left];
    }

    /** The violation, which phpArkitect's matching then pairs at the same file and line only. */
    private static function pinned(Violation $violation): Violation
    {
        return new Violation($violation->getFqcn()."\0".$violation->getFilePath()."\0".$violation->getLine(), $violation->getError(), $violation->getLine(), $violation->getFilePath());
    }

    /**
     * What a guard issue accepts in the baseline: a dependency of its file. An issue is baselined
     * only when the violations of every rule it breaks are, so its rule need not be part of it.
     */
    private static function acceptance(Finding $issue): string
    {
        return $issue->file."\0".GuardViolations::dependency($issue);
    }

    /**
     * @return list<Finding>
     */
    private function issues(Migration $migration, string $workspace): array
    {
        $base = tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $toml = $base.'.toml';
        file_put_contents($toml, $this->writer->write($migration));
        try {
            return $this->mago->guardIssues($toml, $workspace);
        } finally {
            @unlink($toml);
            @unlink($base);
        }
    }

    private static function string(string $value): string
    {
        return json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
    }
}
