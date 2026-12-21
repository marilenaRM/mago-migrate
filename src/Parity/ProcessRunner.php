<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

final class ProcessRunner
{
    /**
     * @param list<string> $command
     * @param list<int>    $successCodes
     * @param array<string, string> $environment added to the current process's
     *
     * @return string the command's standard output
     */
    public function run(array $command, string $workingDirectory, array $successCodes = [0], array $environment = []): string
    {
        // Files, not pipes: a tool filling one pipe while the other is read would block forever.
        $stdout = tmpfile();
        $stderr = tmpfile();
        if (false === $stdout || false === $stderr) {
            throw new \RuntimeException('Cannot create temporary files for a process output.');
        }

        $process = proc_open($command, [1 => $stdout, 2 => $stderr], $pipes, $workingDirectory, [] === $environment ? null : [...getenv(), ...$environment]);
        if (false === $process) {
            throw new \RuntimeException(\sprintf('Cannot start "%s".', $command[0]));
        }
        $exitCode = proc_close($process);

        rewind($stdout);
        rewind($stderr);
        $output = (string) stream_get_contents($stdout);
        $errors = (string) stream_get_contents($stderr);

        if (!\in_array($exitCode, $successCodes, true)) {
            throw new \RuntimeException(\sprintf("\"%s\" failed with exit code %d:\n%s", implode(' ', $command), $exitCode, $errors ?: $output));
        }

        return $output;
    }
}
