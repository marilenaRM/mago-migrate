<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;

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
    public function check(Migration $migration, string $source, string $workspace): PhpcsParity
    {
        $workspace = realpath($workspace) ?: $workspace;
        $before = $this->phpcs->run($source, $workspace, $migration->paths);
        $relative = static fn (string $file, string $root): string => str_starts_with($file, $root.'/') ? substr($file, \strlen($root) + 1) : throw new \RuntimeException(\sprintf('%s is outside of %s.', $file, $root));
        $code = new CodeCopy($workspace, array_map(static fn (string $file): string => $relative($file, $workspace), $before->files), $this->process);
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

        $codes = [];
        $formatted = [];
        foreach ($migration->translations as $translation) {
            $codes[$translation->sourceRule] = $translation->magoCodes();
            if (Status::Missing !== $translation->status && [] === $translation->magoCodes()) {
                $formatted[$translation->sourceRule] = [0, []];
            }
        }

        // What PHP_CodeSniffer reports before it stops on an error says nothing of the rest of the file.
        $aborted = [];
        foreach ([[$before, $workspace], [$after, $copy]] as [$run, $root]) {
            foreach ($run->aborted as $file => $message) {
                $aborted[$relative($file, $root)] = $message;
            }
        }

        $checked = array_flip($before->files);
        $findings = [];
        foreach ($before->findings as $finding) {
            $file = $relative($finding->file, $workspace);
            if (isset($aborted[$file])) {
                continue;
            }
            if (isset($formatted[$finding->check])) {
                ++$formatted[$finding->check][0];
            } else {
                // A sniff may have several messages for one line, a lint rule has one.
                $findings[$finding->check.' '.$finding->location()] ??= $this->relativeTo($finding, $file);
            }
        }
        foreach ($after->findings as $finding) {
            $file = $relative($finding->file, $copy);
            if (isset($formatted[$finding->check]) && !isset($aborted[$file])) {
                $formatted[$finding->check][1][] = $this->relativeTo($finding, $file);
            }
        }
        ksort($formatted);

        $mago = [];
        foreach ($issues as $issue) {
            $file = realpath(str_starts_with($issue->file, '/') ? $issue->file : $workspace.'/'.$issue->file) ?: $issue->file;
            // The ruleset may leave out files Mago reads.
            if (isset($checked[$file]) && !isset($aborted[$relative($file, $workspace)])) {
                $mago[$issue->check.' '.$file.':'.$issue->line] ??= $this->relativeTo($issue, $relative($file, $workspace));
            }
        }

        return new PhpcsParity(
            \count($before->files),
            (new CodeMatcher(shared: true))->compare(array_values($findings), array_values($mago), $codes),
            array_filter($formatted, static fn (array $counts): bool => 0 !== $counts[0] || [] !== $counts[1]),
            $changed,
            $added,
            $removed,
            $aborted,
        );
    }

    private function relativeTo(Finding $finding, string $file): Finding
    {
        return new Finding($file, $finding->line, $finding->check, $finding->message, $finding->endLine, $finding->reason);
    }
}
