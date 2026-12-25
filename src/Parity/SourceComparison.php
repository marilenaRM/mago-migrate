<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;

/**
 * Sets two runs of a source tool, on the code and on a copy Mago formatted, against Mago's lint issues.
 */
final readonly class SourceComparison
{
    /**
     * @param string $workspace where the first run's files are
     * @param string $copy      where the second one's are
     */
    public function __construct(
        private string $workspace,
        private string $copy,
    ) {
    }

    /**
     * @param list<Finding> $issues  Mago's, on absolute paths or relative to the workspace, of the migration's codes
     * @param list<string>  $changed files the formatter rewrote
     * @param list<string>  $fixed   source rules to count before and after too, though a lint rule takes them over: Mago fixed the copy with it
     */
    public function compare(Migration $migration, SourceRun $before, SourceRun $after, array $issues, array $changed, int $added, int $removed, array $fixed = []): SourceParity
    {
        $codes = [];
        $formatted = [];
        foreach ($migration->translations as $translation) {
            if (Status::Missing !== $translation->status && ([] === $translation->magoCodes() || \in_array($translation->sourceRule, $fixed, true))) {
                $formatted[$translation->sourceRule] = [0, []];
            } else {
                $codes[$translation->sourceRule] = $translation->magoCodes();
            }
        }
        if ([] !== $fixed) {
            $compared = array_merge(...array_values($codes));
            $issues = array_filter($issues, static fn (Finding $issue): bool => \in_array($issue->check, $compared, true));
        }

        // What a tool reports before it stops on an error says nothing of the rest of the file.
        $aborted = [];
        foreach ([[$before, $this->workspace], [$after, $this->copy]] as [$run, $root]) {
            foreach ($run->aborted as $file => $message) {
                $aborted[self::relative($file, $root)] = $message;
            }
        }

        $checked = array_flip($before->files);
        $findings = [];
        foreach ($before->findings as $finding) {
            $file = self::relative($finding->file, $this->workspace);
            if (isset($aborted[$file])) {
                continue;
            }
            if (isset($formatted[$finding->check])) {
                ++$formatted[$finding->check][0];
            } else {
                // A rule may have several messages for one line, a lint rule has one.
                $findings[$finding->check.' '.$finding->location()] ??= $this->relativeTo($finding, $file);
            }
        }
        foreach ($after->findings as $finding) {
            $file = self::relative($finding->file, $this->copy);
            if (isset($formatted[$finding->check]) && !isset($aborted[$file])) {
                $formatted[$finding->check][1][] = $this->relativeTo($finding, $file);
            }
        }
        ksort($formatted);

        $mago = [];
        foreach ($issues as $issue) {
            $file = str_starts_with($issue->file, '/') ? $issue->file : $this->workspace.'/'.$issue->file;
            // A linked file may be known by the link.
            $file = isset($checked[$file]) ? $file : (realpath($file) ?: $issue->file);
            // The source tool may leave out files Mago reads.
            if (isset($checked[$file]) && !isset($aborted[self::relative($file, $this->workspace)])) {
                $mago[$issue->check.' '.$file.':'.$issue->line] ??= $this->relativeTo($issue, self::relative($file, $this->workspace));
            }
        }

        return new SourceParity(
            \count($before->files),
            (new CodeMatcher(shared: true))->compare(array_values($findings), array_values($mago), $codes),
            array_filter($formatted, static fn (array $counts): bool => 0 !== $counts[0] || [] !== $counts[1]),
            $changed,
            $added,
            $removed,
            $aborted,
        );
    }

    public static function relative(string $file, string $root): string
    {
        return str_starts_with($file, $root.'/') ? substr($file, \strlen($root) + 1) : throw new \RuntimeException(\sprintf('%s is outside of %s.', $file, $root));
    }

    private function relativeTo(Finding $finding, string $file): Finding
    {
        return new Finding($file, $finding->line, $finding->check, $finding->message, $finding->endLine, $finding->reason);
    }
}
