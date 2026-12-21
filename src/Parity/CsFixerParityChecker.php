<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\CsFixer\CsFixerMapping;
use MagoMigrate\CsFixer\RulesReader;
use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;

/**
 * Runs Mago with the migrated configuration on a copy of the code, as a user would to take
 * over from PHP-CS-Fixer (`mago lint --fix`, then `mago fmt`), then asks PHP-CS-Fixer, with the
 * original configuration, what it would change before and after.
 *
 * Whatever Mago changes in code PHP-CS-Fixer accepts is reformatting the migration costs.
 */
final readonly class CsFixerParityChecker
{
    public function __construct(
        private string $phpCsFixer,
        private string $mago,
        private ProcessRunner $process = new ProcessRunner(),
        private ConfigWriter $writer = new ConfigWriter(),
        private RulesReader $reader = new RulesReader(),
    ) {
    }

    /**
     * @param string       $source the PHP-CS-Fixer configuration file or rule list the migration was made from
     * @param list<string> $paths  relative to $workspace
     */
    public function check(Migration $migration, string $source, string $workspace, array $paths): FormattingParity
    {
        $copy = sys_get_temp_dir().'/mago-migrate-'.bin2hex(random_bytes(6));
        mkdir($copy);

        try {
            $files = $this->copy($workspace, $this->files($source, $workspace, $paths), $copy);
            $before = $this->phpCsFixer($source, $workspace, $workspace, $files, $copy);
            file_put_contents($copy.'/mago.toml', $this->writer->write($migration->withPaths($paths)));
            $this->applyMago($migration, $copy);
            [$changed, $added, $removed] = $this->diff($workspace, $copy, $files);
            $after = $this->phpCsFixer($source, $workspace, $copy, $files, $copy);
        } finally {
            $this->remove($copy);
        }

        return new FormattingParity(\count($files), $before, $after, $changed, $added, $removed);
    }

    /**
     * @return list<string> the flags `mago lint --fix` needs to apply every translated fix
     */
    public static function fixFlags(Migration $migration): array
    {
        return [] === array_intersect_key(array_flip(CsFixerMapping::POTENTIALLY_UNSAFE_FIXES), $migration->lintRules()) ? [] : ['--potentially-unsafe'];
    }

    /**
     * The files under the paths that PHP-CS-Fixer checks: its configuration's finder decides, as
     * it excludes fixtures and generated code.
     *
     * @param list<string> $paths
     *
     * @return list<string> relative to the workspace
     */
    private function files(string $source, string $workspace, array $paths): array
    {
        $listed = $this->reader->files($source);
        $files = [];
        foreach ($paths as $path) {
            $root = $workspace.'/'.$path;
            $candidates = is_dir($root)
                ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS))
                : [new \SplFileInfo($root)];
            foreach ($candidates as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile()) {
                    continue;
                }
                $absolute = (string) ($file->getRealPath() ?: $file->getPathname());
                if (null === $listed ? 'php' === $file->getExtension() : \in_array($absolute, $listed, true)) {
                    $files[] = substr($file->getPathname(), \strlen($workspace) + 1);
                }
            }
        }
        sort($files);

        return $files;
    }

    /**
     * @param list<string> $files relative to the workspace
     *
     * @return list<string>
     */
    private function copy(string $workspace, array $files, string $copy): array
    {
        foreach ($files as $file) {
            if (!is_dir(\dirname($copy.'/'.$file))) {
                mkdir(\dirname($copy.'/'.$file), 0o777, true);
            }
            copy($workspace.'/'.$file, $copy.'/'.$file);
        }

        return $files;
    }

    private function applyMago(Migration $migration, string $copy): void
    {
        $command = [$this->mago, '--workspace', $copy, '--config', $copy.'/mago.toml', '--no-version-check', '--colors', 'never'];
        $rules = array_keys($migration->lintRules());
        if ([] !== $rules) {
            // Mago exits 1 when issues remain that it cannot fix.
            $this->process->run([...$command, 'lint', '--fix', ...self::fixFlags($migration), '--only', implode(',', $rules)], $copy, [0, 1]);
        }
        $this->process->run([...$command, 'fmt'], $copy, [0, 1]);
    }

    /**
     * @param list<string> $files
     *
     * @return array{list<string>, int, int} the files Mago changed, and the lines it added and removed
     */
    private function diff(string $workspace, string $copy, array $files): array
    {
        $changed = [];
        $added = 0;
        $removed = 0;
        foreach ($files as $file) {
            $before = (string) file_get_contents($workspace.'/'.$file);
            $after = (string) file_get_contents($copy.'/'.$file);
            if ($before === $after) {
                continue;
            }
            $changed[] = $file;
            $output = $this->process->run(['git', 'diff', '--no-index', '--numstat', '--', $workspace.'/'.$file, $copy.'/'.$file], $copy, [0, 1]);
            if (1 === preg_match('/^(\d+)\s+(\d+)/', $output, $matches)) {
                $added += (int) $matches[1];
                $removed += (int) $matches[2];
            }
        }

        return [$changed, $added, $removed];
    }

    /**
     * @param string       $root    where the files are: the workspace, or Mago's copy of it
     * @param list<string> $files   relative to the root
     * @param string       $scratch a directory for the configuration PHP-CS-Fixer runs with
     *
     * @return array<string, list<string>> fixer => files it would change
     */
    private function phpCsFixer(string $source, string $workspace, string $root, array $files, string $scratch): array
    {
        $copies = var_export(array_map(static fn (string $file): string => $root.'/'.$file, $files), true);
        $config = is_file($source)
            ? \sprintf('$config = require %s;', var_export(realpath($source), true))
            : \sprintf('$config = (new PhpCsFixer\Config())->setRiskyAllowed(true)->setRules(%s);', var_export(RulesReader::ruleList($source), true));
        file_put_contents($scratch.'/.php-cs-fixer.parity.php', <<<PHP
            <?php
            {$config}
            return \$config->setFinder(new ArrayIterator(array_map(static fn (string \$file): SplFileInfo => new SplFileInfo(\$file), {$copies})))->setUsingCache(false);
            PHP);

        // PHP-CS-Fixer exits 8 when files need fixing.
        $output = $this->process->run([\PHP_BINARY, $this->phpCsFixer, 'fix', '--dry-run', '-v', '--format=json', '--show-progress=none', '--config='.$scratch.'/.php-cs-fixer.parity.php'], $workspace, [0, 8]);
        /** @var array{files: list<array{name: string, appliedFixers?: list<string>}>} $report */
        $report = json_decode($output, true, flags: \JSON_THROW_ON_ERROR);

        $remaining = [];
        foreach ($report['files'] as $file) {
            // PHP-CS-Fixer names a file relative to where it runs when it is under it, absolute otherwise.
            $name = str_starts_with($file['name'], '/') ? $file['name'] : $workspace.'/'.$file['name'];
            foreach (array_unique([$root, realpath($root) ?: $root]) as $prefix) {
                if (str_starts_with($name, $prefix.'/')) {
                    $name = substr($name, \strlen($prefix) + 1);

                    break;
                }
            }
            foreach ($file['appliedFixers'] ?? [] as $fixer) {
                $remaining[$fixer][] = $name;
            }
        }
        ksort($remaining);

        return $remaining;
    }

    private function remove(string $directory): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
        }
        rmdir($directory);
    }
}
