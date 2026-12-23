<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

final readonly class PhpcsRunner
{
    public function __construct(
        private string $binary,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param string       $standard  a ruleset file, or standard names
     * @param string       $directory where PHP_CodeSniffer runs
     * @param list<string> $paths     relative to it, or absolute
     */
    public function run(string $standard, string $directory, array $paths): SourceRun
    {
        // What the ruleset sets for its own runs, such as a report file or a cache, must not apply here.
        $output = $this->process->run(
            [\PHP_BINARY, '-d', 'memory_limit=-1', $this->binary, '--standard='.$standard, '--report=json', '-q', '--no-cache', '--no-colors', '--basepath=', '--parallel=4', ...$paths],
            $directory,
            // 1 and 2 for findings, 3 for both kinds in version 4.
            [0, 1, 2, 3],
        );
        $start = strpos($output, '{"totals":');
        if (false === $start) {
            throw new \RuntimeException("PHP_CodeSniffer printed no report:\n".$output);
        }

        /** @var array{files: array<string, array{messages: list<array{message: string, source: string, line: int}>}>} $report */
        $report = json_decode(substr($output, $start), true, flags: \JSON_THROW_ON_ERROR);

        $files = [];
        $findings = [];
        $aborted = [];
        foreach ($report['files'] as $file => $result) {
            $path = str_starts_with($file, '/') ? $file : $directory.'/'.$file;
            $files[] = $path = realpath($path) ?: $path;
            foreach ($result['messages'] as $message) {
                // `Internal.*` messages are about the run, such as a file without PHP code.
                if (\in_array($message['source'], ['Internal.Exception', 'Internal.Tokenizer.Exception'], true)) {
                    $aborted[$path] = 'PHP_CodeSniffer stopped on an error: '.rtrim($message['message'], '.');
                } elseif (!str_starts_with($message['source'], 'Internal.')) {
                    $findings[] = new Finding($path, $message['line'], implode('.', \array_slice(explode('.', $message['source']), 0, 3)), $message['message']);
                }
            }
        }

        sort($files);
        usort($findings, static fn (Finding $a, Finding $b): int => [$a->file, $a->line, $a->check] <=> [$b->file, $b->line, $b->check]);

        return new SourceRun($files, $findings, $aborted);
    }
}
