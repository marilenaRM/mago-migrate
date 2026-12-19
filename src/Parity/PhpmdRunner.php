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
     *
     * @return list<Finding>
     */
    public function run(string $ruleset, array $paths, string $workingDirectory): array
    {
        // PHPMD exits 2 when it finds violations, 3 when it could not process some files: its report still holds the rest.
        $output = $this->process->run([PHP_BINARY, $this->binary, implode(',', $paths), 'json', $ruleset], $workingDirectory, [0, 2, 3]);

        /** @var array{files?: list<array{file: string, violations: list<array{beginLine: int, endLine: int, rule: string, description: string}>}>, errors?: list<array{fileName: string, message: string}>} $report */
        $report = json_decode($output, true, flags: \JSON_THROW_ON_ERROR);

        foreach ($report['errors'] ?? [] as $error) {
            fwrite(\STDERR, \sprintf("PHPMD could not process %s, left out of the comparison: %s\n", $error['fileName'], $error['message']));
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

        return array_values($findings);
    }
}
