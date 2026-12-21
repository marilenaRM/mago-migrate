<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * Runs `deptrac analyse` and reads its violations.
 */
final readonly class DeptracRunner
{
    private const string VIOLATION = '/^(?<depender>\S+) must not depend on (?<dependent>\S+) \((?<layers>.+)\)$/s';

    public function __construct(
        private string $binary,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @return list<Finding> one per violation, checked as `Layer <the layer depended on>`, the dependent class as message
     */
    /**
     * @param list<string> $layers the layer names of the configuration, to tell them apart when one holds ` on `
     *
     * @return list<Finding>
     */
    public function run(string $config, string $workspace, array $layers): array
    {
        $base = tempnam(sys_get_temp_dir(), 'mago-migrate-deptrac-');
        $output = $base.'.json';
        try {
            // Deptrac exits non-zero when it reports violations.
            $console = $this->process->run([$this->binary, 'analyse', '--config-file='.$config, '--formatter=json', '--output='.$output, '--no-progress', '--cache-file='.$base.'.cache'], $workspace, [0, 1, 2, 3]);
            $json = @file_get_contents($output);
            if (false === $json || '' === $json) {
                throw new \RuntimeException("Deptrac wrote no report:\n".trim($console));
            }

            return self::read($json, $layers);
        } finally {
            @unlink($output);
            @unlink($base.'.cache');
            @unlink($base);
        }
    }

    /**
     * @param list<string> $layers the layer names of the configuration
     *
     * @return list<Finding>
     */
    public static function read(string $json, array $layers): array
    {
        /** @var array{files?: array<string, array{messages: list<array{message: string, line: int, type: string}>}>|list<never>} $report */
        $report = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        $findings = [];
        foreach ($report['files'] ?? [] as $file => $result) {
            foreach ($result['messages'] as $message) {
                if ('error' !== $message['type']) {
                    continue;
                }
                $violation = self::violation($message['message'], $layers);
                if (null === $violation) {
                    throw new \RuntimeException(\sprintf('Unexpected Deptrac error in %s: %s', $file, $message['message']));
                }
                $findings[] = new Finding(realpath((string) $file) ?: (string) $file, $message['line'], 'Layer '.$violation[1], $violation[0]);
            }
        }

        return $findings;
    }

    /**
     * @param list<string> $layers
     *
     * @return array{string, string}|null the class depended on and its layer, from a message in Deptrac's words
     */
    public static function violation(string $message, array $layers): ?array
    {
        if (1 !== preg_match(self::VIOLATION, $message, $matches)) {
            return null;
        }
        $to = self::dependedOn($matches['layers'], $layers);

        return null === $to ? null : [$matches['dependent'], $to];
    }

    /**
     * @param list<string> $layers
     */
    private static function dependedOn(string $pair, array $layers): ?string
    {
        foreach ($layers as $from) {
            foreach ($layers as $to) {
                if ($pair === $from.' on '.$to) {
                    return $to;
                }
            }
        }

        return null;
    }
}
