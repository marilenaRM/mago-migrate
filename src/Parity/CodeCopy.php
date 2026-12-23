<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * A copy of some of the workspace's files, for Mago to rewrite.
 */
final readonly class CodeCopy
{
    public string $directory;

    /**
     * @param list<string> $files relative to the workspace
     */
    public function __construct(
        private string $workspace,
        public array $files,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
        $directory = sys_get_temp_dir().'/mago-migrate-'.bin2hex(random_bytes(6));
        mkdir($directory);
        // The tools report real paths.
        $this->directory = realpath($directory) ?: $directory;
        foreach ($files as $file) {
            if (!is_dir(\dirname($this->directory.'/'.$file))) {
                mkdir(\dirname($this->directory.'/'.$file), 0o777, true);
            }
            copy($workspace.'/'.$file, $this->directory.'/'.$file);
        }
    }

    /**
     * @return array{list<string>, int, int} the files changed since, and the lines added and removed
     */
    public function diff(): array
    {
        $changed = [];
        $added = 0;
        $removed = 0;
        foreach ($this->files as $file) {
            $original = $this->workspace.'/'.$file;
            $copy = $this->directory.'/'.$file;
            if (file_get_contents($original) === file_get_contents($copy)) {
                continue;
            }
            $changed[] = $file;
            $output = $this->process->run(['git', 'diff', '--no-index', '--numstat', '--', $original, $copy], $this->directory, [0, 1]);
            if (1 === preg_match('/^(\d+)\s+(\d+)/', $output, $matches)) {
                $added += (int) $matches[1];
                $removed += (int) $matches[2];
            }
        }

        return [$changed, $added, $removed];
    }

    public function remove(): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
        }
        rmdir($this->directory);
    }
}
