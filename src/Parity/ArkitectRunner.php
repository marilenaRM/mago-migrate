<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * Runs `phparkitect check` and reads its violations.
 */
final readonly class ArkitectRunner
{
    public function __construct(
        private string $binary,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param string|null $baseline the phpArkitect baseline to apply; null for none
     *
     * @return list<array{class: string, error: string, line: int|null}> in phpArkitect's words: the class, the error, and its line when it has one
     */
    public function run(string $config, string $workspace, ?string $baseline = null): array
    {
        // phpArkitect exits 1 when it reports violations; it reads a baseline in the workspace unless told otherwise.
        $json = $this->process->run([PHP_BINARY, $this->binary, 'check', '--config='.$config, '--format=json', null === $baseline ? '--skip-baseline' : '--use-baseline='.$baseline, '--no-interaction'], $workspace, [0, 1]);

        return self::read($json);
    }

    /**
     * @return list<array{class: string, error: string, line: int|null}>
     */
    public static function read(string $json): array
    {
        // Text before the report: phpArkitect prints its progress on the same output.
        $start = strpos($json, '{');
        if (false === $start) {
            throw new \RuntimeException("phpArkitect wrote no report:\n".trim($json));
        }
        /** @var array{details?: array<string, list<array{error: string, line?: int}>>} $report */
        $report = json_decode(substr($json, $start), true, flags: \JSON_THROW_ON_ERROR);
        $violations = [];
        foreach ($report['details'] ?? [] as $class => $errors) {
            foreach ($errors as $error) {
                $violations[] = ['class' => (string) $class, 'error' => $error['error'], 'line' => $error['line'] ?? null];
            }
        }

        return $violations;
    }
}
