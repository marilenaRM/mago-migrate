<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * Runs PHPMD with its JSON report and reads its violations.
 */
final readonly class PhpmdRunner
{
    public function __construct(
        private string $binary,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param list<string> $paths
     */
    public function run(string $ruleset, array $paths, string $workingDirectory): PhpmdReport
    {
        // PHPMD exits 2 when it finds violations, 3 when it could not process some files: its report still holds the rest.
        $output = $this->process->run([PHP_BINARY, $this->binary, implode(',', $paths), 'json', $ruleset], $workingDirectory, [0, 2, 3]);

        return self::read($output);
    }

    public static function read(string $output): PhpmdReport
    {
        /** @var array{files?: list<array{file: string, violations: list<array{beginLine: int, endLine: int, rule: string, description: string}>}>, errors?: list<array{fileName: string, message: string}>} $report */
        $report = json_decode($output, true, flags: \JSON_THROW_ON_ERROR);

        $unprocessed = [];
        foreach ($report['errors'] ?? [] as $error) {
            // When PDepend cannot parse a file, PHPMD leaves the name empty and only gives it at the end of the message's first line.
            $file = '' !== $error['fileName'] ? $error['fileName'] : (1 === preg_match('~ file: (.+?)\.?$~m', $error['message'], $match) ? $match[1] : '');
            if ('' === $file) {
                fwrite(\STDERR, \sprintf("PHPMD could not process a file it does not name, kept in the comparison: %s\n", $error['message']));

                continue;
            }

            $unprocessed[] = realpath($file) ?: $file;
            fwrite(\STDERR, \sprintf("PHPMD could not process %s, left out of the comparison: %s\n", $file, $error['message']));
        }

        $findings = [];
        foreach ($report['files'] ?? [] as $file) {
            foreach ($file['violations'] as $violation) {
                $finding = new Finding(realpath($file['file']) ?: $file['file'], $violation['beginLine'], $violation['rule'], $violation['description'], $violation['endLine']);
                // PHPMD reports each variable name finding of a trait twice; these rules report a name once per scope.
                $key = \in_array($finding->check, ['ShortVariable', 'LongVariable'], true) ? $finding->location().' '.$finding->message : \count($findings);
                $findings[$key] = $finding;
            }
        }

        return new PhpmdReport(array_values($findings), $unprocessed);
    }
}
