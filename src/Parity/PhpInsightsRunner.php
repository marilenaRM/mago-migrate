<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\PhpInsights\Config;

final readonly class PhpInsightsRunner
{
    public function __construct(
        private string $binary,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param string|null $file      the configuration file, absolute; null for the defaults
     * @param string      $workspace the project
     * @param string      $directory where the files are: the workspace, or a copy of them, where PHP Insights runs
     * @param Config      $config    what $file amounts to in the workspace
     * @param string      $scratch   a directory for the configuration PHP Insights runs with
     */
    public function run(?string $file, string $workspace, string $directory, Config $config, string $scratch): SourceRun
    {
        // Not named *.php: PHP Insights would check it with the code.
        // Checking the dependencies needs the network, and the requirements only change the exit code.
        $configuration = $scratch.'/phpinsights-parity.config';
        $paths = array_map(static fn (string $path): string => $path === $workspace ? $directory : $directory.'/'.SourceComparison::relative($path, $workspace), $config->paths);
        // The configuration may name the project's files itself, with `__DIR__`: on a copy, the copy's count.
        file_put_contents($configuration, \sprintf(
            "<?php\n\n\$config = %s;\narray_walk_recursive(\$config, static function (mixed &\$value): void {\n    \$value = is_string(\$value) && str_starts_with(\$value, %s) ? %s.substr(\$value, %d) : \$value;\n});\n\$config['paths'] = %s;\n\$config['preset'] = %s;\n\$config['remove'][] = NunoMaduro\\PhpInsights\\Domain\\Insights\\ForbiddenSecurityIssues::class;\nunset(\$config['requirements']);\n\nreturn \$config;\n",
            null === $file ? '[]' : 'require '.var_export($file, true),
            var_export($workspace.'/', true),
            var_export($directory.'/', true),
            \strlen($workspace) + 1,
            var_export($paths, true),
            var_export($config->preset, true),
        ));
        $output = $this->process->run(
            [\PHP_BINARY, '-d', 'memory_limit=-1', $this->binary, 'analyse', '--config-path='.$configuration, '--format=json', '--no-interaction', ...(null === $config->composer ? [] : ['--composer='.$config->composer]), ...$paths],
            $directory,
            [0, 1],
        );
        $start = strpos($output, '{"summary":');
        if (false === $start) {
            throw new \RuntimeException("PHP Insights printed no report:\n".$output);
        }
        // Advice may follow the report.
        $report = json_decode(strtok(substr($output, $start), "\n") ?: '', true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($report));

        $names = [];
        foreach ($config->insights as $insight) {
            $names[$insight->class] = $insight;
        }
        $common = $directory.substr($config->commonPath, \strlen($workspace));
        $findings = [];
        foreach (array_diff_key($report, ['summary' => true]) as $category) {
            /** @var list<array{title: string, insightClass: string, file?: string, line?: int, function?: string, message?: string}> $category */
            foreach ($category as $finding) {
                $insight = $names[$finding['insightClass']] ?? null;
                // A check on the whole project names no file.
                if (null === $insight || !isset($finding['file'])) {
                    continue;
                }
                // Its own checks may write the line after the file.
                $parts = explode(':', $finding['file'], 2);
                $name = $parts[0];
                $line = $parts[1] ?? null;
                $path = str_starts_with($name, '/') ? $name : rtrim($common, '/').'/'.$name;
                $path = realpath($path) ?: $path;
                $line = null === $line ? $finding['line'] ?? null : (int) $line;
                $end = null;
                if (isset($finding['function'])) {
                    // The line, if any, is the function's rank in the file.
                    $line = self::declaration($path, $finding['function']);
                } elseif (null === $line) {
                    // A finding on a file: any issue in it matches.
                    [$line, $end] = [1, \PHP_INT_MAX];
                }
                $findings[] = new Finding($path, $line, $insight->name, $finding['message'] ?? $finding['title'], $end);
            }
        }
        usort($findings, static fn (Finding $a, Finding $b): int => [$a->file, $a->line, $a->check] <=> [$b->file, $b->line, $b->check]);

        return new SourceRun(array_map(static fn (string $checked): string => $directory.'/'.SourceComparison::relative($checked, $workspace), $config->files), $findings);
    }

    private static function declaration(string $file, string $function): int
    {
        return 1 === preg_match('/\bfunction\s+&?\s*'.preg_quote($function, '/').'\s*\(/i', (string) file_get_contents($file), $matches, \PREG_OFFSET_CAPTURE)
            ? substr_count((string) file_get_contents($file), "\n", 0, $matches[0][1]) + 1
            : 1;
    }
}
