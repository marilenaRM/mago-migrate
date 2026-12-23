<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * Runs `mago lint`, `mago analyze` and `mago guard` with a given configuration and keeps the
 * issues of the codes asked for.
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
     * @return list<Finding> every `mago guard` issue, its code as check and the symbol depended on as message
     */
    public function guard(string $config, string $workspace): array
    {
        $findings = [];
        foreach ($this->guardIssues($config, $workspace) as $finding) {
            $symbol = 1 === preg_match('/`([^`]+)`/', $finding->message, $matches) ? ltrim($matches[1], '\\') : $finding->message;
            $findings[] = new Finding($finding->file, $finding->line, $finding->check, $symbol, $finding->endLine);
        }

        return $findings;
    }

    /**
     * @param list<string>|null $codes   null for every code
     * @param list<string>      $options more `mago analyze` options
     *
     * @return list<Finding> the `mago analyze` issues of those codes as Mago reports them, on absolute paths
     */
    public function analyzeIssues(string $config, string $workspace, ?array $codes, array $options = []): array
    {
        return $this->issues('analyze', $config, $workspace, $codes, $options);
    }

    /**
     * @param list<string>|null $codes
     * @param list<string>      $options
     *
     * @return list<Finding>
     */
    private function issues(string $subcommand, string $config, string $workspace, ?array $codes, array $options = [], bool $resolveLinks = true): array
    {
        $command = [$this->binary, '--workspace', $workspace, '--config', $config, '--no-version-check', '--colors', 'never', $subcommand, '--reporting-format', 'json', ...$options];
        $findings = [];
        foreach ($this->read($this->process->run($command, $workspace, [0, 1]), $codes, $resolveLinks) as $finding) {
            $file = str_starts_with($finding->file, '/') ? $finding->file : $workspace.'/'.$finding->file;
            $findings[] = new Finding($resolveLinks ? (realpath($file) ?: $file) : $file, $finding->line, $finding->check, $finding->message, $finding->endLine, $finding->reason);
        }

        return $findings;
    }

    /**
     * @param list<string> $rules
     *
     * @return list<Finding> the `mago lint` issues of those rules as Mago reports them, on absolute paths
     */
    public function lintIssues(string $config, string $workspace, array $rules): array
    {
        return $this->issues('lint', $config, $workspace, $rules);
    }

    /**
     * @return list<Finding> the `mago twig:lint` issues, on absolute paths, a linked template under the link's; `twig-syntax-error` and `twig-depth-limit` for the templates Mago cannot read
     */
    public function twigIssues(string $config, string $workspace): array
    {
        return $this->issues('twig:lint', $config, $workspace, null, resolveLinks: false);
    }

    /**
     * @return list<string> every issue code of `mago analyze`
     */
    public function analyzerCodes(): array
    {
        // In an empty directory: Mago would read the configuration file of the one it runs in.
        $directory = sys_get_temp_dir().'/mago-migrate-codes-'.bin2hex(random_bytes(6));
        mkdir($directory);
        try {
            /** @var list<string> $codes */
            $codes = json_decode($this->process->run([$this->binary, '--no-version-check', 'analyze', '--list-codes'], $directory), true, flags: \JSON_THROW_ON_ERROR);
        } finally {
            rmdir($directory);
        }

        return $codes;
    }

    /**
     * `mago analyze` alone, keeping the issues whose code starts with $codePrefix, the prefix left out:
     * an analyzer plugin's codes are its own identifiers, unknown in advance.
     *
     * @return list<Finding> on absolute paths
     */
    public function analyze(string $config, string $workspace, string $codePrefix): array
    {
        $findings = [];
        foreach ($this->analyzeIssues($config, $workspace, null) as $finding) {
            if (str_starts_with($finding->check, $codePrefix)) {
                $findings[] = new Finding($finding->file, $finding->line, substr($finding->check, \strlen($codePrefix)), $finding->message, $finding->endLine);
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding> the issues of `mago guard` as it reports them, on absolute paths
     */
    public function guardIssues(string $config, string $workspace): array
    {
        $command = [$this->binary, '--workspace', $workspace, '--config', $config, '--no-version-check', '--colors', 'never', 'guard', '--reporting-format', 'json'];
        $findings = [];
        foreach ($this->read($this->process->run($command, $workspace, [0, 1])) as $finding) {
            $file = str_starts_with($finding->file, '/') ? $finding->file : $workspace.'/'.$finding->file;
            $findings[] = new Finding(realpath($file) ?: $file, $finding->line, $finding->check, $finding->message, $finding->endLine, $finding->reason);
        }

        return $findings;
    }

    /**
     * @param list<string>|null $codes null for every code
     *
     * @return list<Finding>
     */
    private function read(string $output, ?array $codes = null, bool $resolveLinks = true): array
    {
        /** @var array{issues: list<array{code: string, message: string, notes?: list<string>, annotations: list<array{kind: string, span: array{file_id: array{path: string}, start: array{line: int}, end: array{line: int}}}>}>} $report */
        $report = json_decode($output, true, flags: \JSON_THROW_ON_ERROR);

        $findings = [];
        foreach ($report['issues'] as $issue) {
            if ((null !== $codes && !\in_array($issue['code'], $codes, true)) || [] === $issue['annotations']) {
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
            $notes = $issue['notes'] ?? [];
            $findings[] = new Finding($resolveLinks ? (realpath($path) ?: $path) : $path, $primary['span']['start']['line'], $issue['code'], $issue['message'], $primary['span']['end']['line'], [] === $notes ? null : $notes[\count($notes) - 1]);
        }

        return $findings;
    }
}
