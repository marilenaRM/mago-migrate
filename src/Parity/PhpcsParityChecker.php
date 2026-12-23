<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;

final readonly class PhpcsParityChecker
{
    public function __construct(
        private PhpcsRunner $phpcs,
        private string $mago,
        private ProcessRunner $process = new ProcessRunner(),
        private ConfigWriter $writer = new ConfigWriter(),
    ) {
    }

    /**
     * @param string $source the ruleset the migration was made from: a file, absolute, or standard names
     */
    public function check(Migration $migration, string $source, string $workspace): SourceParity
    {
        $workspace = realpath($workspace) ?: $workspace;
        $before = $this->phpcs->run($source, $workspace, $migration->paths);
        $code = new CodeCopy($workspace, array_map(static fn (string $file): string => SourceComparison::relative($file, $workspace), $before->files), $this->process);
        $copy = $code->directory;

        try {
            // Mago checks the code itself: the types it needs for unused parameters are in its dependencies.
            file_put_contents($copy.'/mago.toml', $this->writer->write($migration));
            $analyzerCodes = array_merge(...array_map(static fn ($translation): array => $translation->analyzerCodes, $migration->translations));
            $issues = (new MagoRunner($this->mago, $this->process))->run($copy.'/mago.toml', $workspace, array_keys($migration->lintRules()), array_values(array_unique($analyzerCodes)));

            $this->process->run([$this->mago, '--workspace', $copy, '--config', $copy.'/mago.toml', '--no-version-check', '--colors', 'never', 'fmt'], $copy, [0, 1]);
            [$changed, $added, $removed] = $code->diff();
            // From the workspace, as before: a ruleset may name standards or files relative to it.
            $after = $this->phpcs->run($source, $workspace, array_map(static fn (string $file): string => $copy.'/'.$file, $code->files));
        } finally {
            $code->remove();
        }
        if (\count($after->files) !== \count($before->files)) {
            throw new \RuntimeException(\sprintf('PHP_CodeSniffer checked %d files, then %d of their copies in %s: an exclude-pattern of the ruleset matches that directory. Set TMPDIR to another one.', \count($before->files), \count($after->files), $copy));
        }

        return (new SourceComparison($workspace, $copy))->compare($migration, $before, $after, $issues, $changed, $added, $removed);
    }
}
