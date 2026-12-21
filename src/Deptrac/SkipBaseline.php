<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;

/**
 * Records Deptrac's skip_violations in a `mago guard` baseline: runs Mago with the migrated
 * configuration and keeps the issues of each skipped class's file on the classes it may use.
 */
final readonly class SkipBaseline
{
    public const string SKIP_NOTE = 'skip_violations';

    public function __construct(
        private MagoRunner $mago,
        private ConfigWriter $writer = new ConfigWriter(),
        private ConfigReader $reader = new ConfigReader(),
        private SymbolScanner $scanner = new SymbolScanner(),
    ) {
    }

    /**
     * Writes the baseline and returns the migration reading it, or the migration as it is
     * when the configuration skips nothing.
     *
     * @param string $baseline where to write the baseline file
     */
    public function record(Migration $migration, string $file, string $baseline): Migration
    {
        $config = $this->reader->read($file);
        if ([] === $config->skipViolations) {
            return $migration;
        }

        [$symbols] = $this->scanner->scan($config);
        $skipped = [];
        foreach ($symbols as $symbol) {
            foreach ($config->skipViolations[$symbol->name] ?? [] as $dependency) {
                $skipped[(string) $symbol->file][ltrim($dependency, '\\')] = true;
            }
        }
        $found = array_fill_keys(array_map(static fn (Symbol $symbol): string => $symbol->name, $symbols), true);
        $unknown = array_values(array_diff(array_keys($config->skipViolations), array_keys($found)));

        $counts = [];
        foreach ($this->issues($migration, $config) as $issue) {
            $dependency = 1 === preg_match('/`\\\\?([^`]+)`/', $issue->message, $matches) ? $matches[1] : null;
            if (null !== $dependency && isset($skipped[$issue->file][$dependency])) {
                $key = Paths::inWorkspace($config->baseDirectory, $issue->file)."\0".$issue->check."\0".$issue->message;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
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

        $unsupported = array_values(array_filter($migration->unsupported, static fn (string $entry): bool => !str_starts_with($entry, self::SKIP_NOTE)));
        if ([] !== $unknown) {
            $unsupported[] = \sprintf('skip_violations of classes not found: %s', implode(', ', $unknown));
        }

        return $migration->withGuardBaseline(
            Paths::relative($config->baseDirectory, (string) realpath($baseline)),
            $unsupported,
            [\sprintf('skip_violations are recorded in the baseline: %d issues of %d %s. Mago keeps them by file and counts them: a further use of a skipped class in that file is reported, and a use by another class of the same file is skipped too.', array_sum($counts), \count($skipped), 1 === \count($skipped) ? 'class' : 'classes')],
        );
    }

    /**
     * @return list<Finding>
     */
    private function issues(Migration $migration, Config $config): array
    {
        $base = tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $toml = $base.'.toml';
        file_put_contents($toml, $this->writer->write($migration));
        try {
            return $this->mago->guardIssues($toml, $config->baseDirectory);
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
