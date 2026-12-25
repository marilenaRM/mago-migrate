<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\PhpInsights\Config;

/**
 * Compares what the lint rules report, line by line, and, for what Mago fixes or formats, what PHP
 * Insights reports before and after, on a copy. It reports a fixer on a file, without a line, so
 * every fixer is on that side.
 */
final readonly class PhpInsightsParityChecker
{
    public function __construct(
        private PhpInsightsRunner $phpInsights,
        private string $mago,
        private ProcessRunner $process = new ProcessRunner(),
        private ConfigWriter $writer = new ConfigWriter(),
    ) {
    }

    /**
     * @param Config      $config what the migration was made from
     * @param string|null $file   the configuration file, absolute; null for the defaults
     */
    public function check(Migration $migration, Config $config, ?string $file, string $workspace): SourceParity
    {
        if ([] === $config->files) {
            throw new \RuntimeException('PHP Insights finds no file: pass --path.');
        }
        $workspace = realpath($workspace) ?: $workspace;
        $fixers = [];
        foreach ($config->insights as $insight) {
            if ($insight->isFixer()) {
                $fixers[] = $insight->name;
            }
        }
        $code = new CodeCopy($workspace, array_map(static fn (string $checked): string => SourceComparison::relative($checked, $workspace), $config->files), $this->process);
        $copy = $code->directory;

        try {
            $before = $this->phpInsights->run($file, $workspace, $workspace, $config, $copy);
            file_put_contents($copy.'/mago.toml', $this->writer->write($migration));
            $issues = (new MagoRunner($this->mago, $this->process))->run(
                $copy.'/mago.toml',
                $workspace,
                array_keys($migration->lintRules()),
                array_values(array_unique(array_merge(...array_map(static fn ($translation): array => $translation->analyzerCodes, $migration->translations)))),
                $migration->extensionCodes(),
            );

            $command = [$this->mago, '--workspace', $copy, '--config', $copy.'/mago.toml', '--no-version-check', '--colors', 'never'];
            $fixes = array_merge(...array_map(static fn ($translation): array => \in_array($translation->sourceRule, $fixers, true) ? array_keys($translation->lintRules) : [], $migration->translations));
            if ([] !== $fixes) {
                $this->process->run([...$command, 'lint', '--fix', ...CsFixerParityChecker::fixFlags($migration), '--only', implode(',', array_unique($fixes))], $copy, [0, 1]);
            }
            $this->process->run([...$command, 'fmt'], $copy, [0, 1]);
            [$changed, $added, $removed] = $code->diff();
            $after = $this->phpInsights->run($file, $workspace, $copy, $config, $copy);
        } finally {
            $code->remove();
        }

        return (new SourceComparison($workspace, $copy))->compare($migration, $before, $after, $issues, $changed, $added, $removed, $fixers);
    }
}
