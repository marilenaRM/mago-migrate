<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * Runs `mago lint` and `mago analyze` with a given configuration and keeps the issues of the
 * codes asked for.
 */
final readonly class MagoRunner
{
    public function __construct(
        private string $binary,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param list<string> $lintRules
     * @param list<string> $analyzerCodes
     * @param list<string> $extensionCodes
     *
     * @return list<Finding>
     */
    public function run(string $config, string $workspace, array $lintRules, array $analyzerCodes, array $extensionCodes = []): array
    {
        $command = [$this->binary, '--workspace', $workspace, '--config', $config, '--no-version-check', '--colors', 'never'];
        $findings = [];

        // Mago exits 1 when it reports issues at or above the fail level.
        // A full run, as the migrated configuration will be used: `--only` would also leave extension rules out.
        if ([] !== $lintRules || [] !== $extensionCodes) {
            $output = $this->process->run([...$command, 'lint', '--reporting-format', 'json'], $workspace, [0, 1]);
            $findings = $this->read($output, [...$lintRules, ...$extensionCodes]);
        }

        if ([] !== $analyzerCodes) {
            $output = $this->process->run([...$command, 'analyze', '--reporting-format', 'json'], $workspace, [0, 1]);
            $findings = [...$findings, ...$this->read($output, $analyzerCodes)];
        }

        return $findings;
    }

    /**
     * @param list<string> $codes
     *
     * @return list<Finding>
     */
    private function read(string $output, array $codes): array
    {
        /** @var array{issues: list<array{code: string, message: string, annotations: list<array{kind: string, span: array{file_id: array{path: string}, start: array{line: int}, end: array{line: int}}}>}>} $report */
        $report = json_decode($output, true, flags: \JSON_THROW_ON_ERROR);

        $findings = [];
        foreach ($report['issues'] as $issue) {
            if (!\in_array($issue['code'], $codes, true) || [] === $issue['annotations']) {
                continue;
            }

            $primary = $issue['annotations'][0];
            foreach ($issue['annotations'] as $annotation) {
                if ('Primary' === $annotation['kind']) {
                    $primary = $annotation;

                    break;
                }
            }

            $path = $primary['span']['file_id']['path'];
            $findings[] = new Finding(realpath($path) ?: $path, $primary['span']['start']['line'], $issue['code'], $issue['message'], $primary['span']['end']['line']);
        }

        return $findings;
    }
}
