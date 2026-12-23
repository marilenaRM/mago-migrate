<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\TwigCsFixer\Config;
use MagoMigrate\TwigCsFixer\Rule;

final readonly class TwigCsFixerParityChecker
{
    /** The issues of a template Mago cannot parse: none of its rules ran on it, and the formatter left it. */
    private const array UNREAD = ['twig-syntax-error', 'twig-depth-limit'];

    public function __construct(
        private TwigCsFixerRunner $twigCsFixer,
        private string $mago,
        private ProcessRunner $process = new ProcessRunner(),
        private ConfigWriter $writer = new ConfigWriter(),
    ) {
    }

    /**
     * @param Config      $config what the migration was made from
     * @param string|null $file   the configuration file, absolute; null for the workspace's, or the defaults
     * @param string|null $directory where Twig-CS-Fixer runs; null for the workspace
     */
    public function check(Migration $migration, Config $config, ?string $file, string $workspace, ?string $directory = null): SourceParity
    {
        $workspace = realpath($workspace) ?: $workspace;
        $directory ??= $workspace;
        $ignored = array_map(static fn (Rule $rule): string => $rule->class, $config->homonyms());
        // Mago finds no other template in a directory.
        $files = array_values(array_filter($config->files, static fn (string $template): bool => str_ends_with($template, '.twig')));
        if ([] === $files) {
            throw new \RuntimeException('Twig-CS-Fixer finds no .twig file: pass --path.');
        }

        $before = $this->twigCsFixer->run($file, $directory, $files, $ignored);
        $code = new CodeCopy($workspace, array_map(static fn (string $template): string => SourceComparison::relative($template, $workspace), $files), $this->process);
        $copy = $code->directory;

        try {
            file_put_contents($copy.'/mago.toml', $this->writer->write($migration));
            $codes = array_keys($migration->lintRules());
            $issues = [];
            $unread = [];
            foreach ((new MagoRunner($this->mago, $this->process))->twigIssues($copy.'/mago.toml', $workspace) as $issue) {
                if (\in_array($issue->check, self::UNREAD, true)) {
                    $unread[$issue->file] = 'Mago cannot read them: '.rtrim($issue->message, '.');
                } elseif (\in_array($issue->check, $codes, true)) {
                    $issues[] = $issue;
                }
            }

            $this->process->run([$this->mago, '--workspace', $copy, '--config', $copy.'/mago.toml', '--no-version-check', '--colors', 'never', 'twig:fmt'], $copy, [0, 1]);
            [$changed, $added, $removed] = $code->diff();
            // From the same directory, as before: a configuration may name files relative to it.
            $after = $this->twigCsFixer->run($file, $directory, array_map(static fn (string $template): string => $copy.'/'.$template, $code->files), $ignored);
        } finally {
            $code->remove();
        }

        return (new SourceComparison($workspace, $copy))->compare(
            $migration,
            new SourceRun($before->files, $before->findings, [...array_intersect_key($unread, array_flip($files)), ...$before->aborted]),
            $after,
            $issues,
            $changed,
            $added,
            $removed,
        );
    }
}
