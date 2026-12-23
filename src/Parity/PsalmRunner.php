<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * Runs Psalm with its JSON report and reads the issues it fails on.
 */
final readonly class PsalmRunner
{
    public function __construct(
        private string $binary,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param string $config    absolute
     * @param string $directory Psalm's root
     *
     * @return list<Finding> one per error, what Psalm shows as `info` left out
     */
    public function run(string $config, string $directory): array
    {
        // Without the baseline, which Mago does not have either, and without a cache to leave behind.
        $command = [\PHP_BINARY, $this->binary, '--config='.$config, '--root='.$directory, '--output-format=json', '--no-progress', '--no-cache', '--ignore-baseline', '--memory-limit=-1'];

        // Psalm exits 2 when it reports errors.
        return self::read($this->process->run($command, $directory, [0, 2]));
    }

    /**
     * @return list<Finding>
     */
    public static function read(string $output): array
    {
        /** @var list<array{severity: string, type: string, message: string, file_path: string, line_from: int, line_to: int, from: int, to: int}> $issues */
        $issues = json_decode($output, true, flags: \JSON_THROW_ON_ERROR);

        $findings = [];
        foreach ($issues as $issue) {
            if ('error' === $issue['severity']) {
                // Psalm repeats an issue of a trait for each class using it: once per place in the code. A property
                // no constructor sets is another problem in each class that inherits it.
                $perClass = \in_array($issue['type'], ['MissingConstructor', 'PropertyNotSetInConstructor'], true) ? $issue['message'] : '';
                $findings[implode("\0", [$issue['type'], $issue['file_path'], $issue['from'], $issue['to'], $perClass])] ??= new Finding(realpath($issue['file_path']) ?: $issue['file_path'], $issue['line_from'], $issue['type'], $issue['message'], $issue['line_to']);
            }
        }

        return array_values($findings);
    }
}
