<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * Runs PHPStan with its JSON report and reads its errors.
 */
final readonly class PhpstanRunner
{
    public function __construct(
        private string $binary,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param string|null $autoloadFile loaded before PHPStan builds its container, as `--autoload-file`
     *
     * @return list<Finding> one per error, its identifier as the check
     */
    public function run(string $config, string $workingDirectory, ?string $autoloadFile = null): array
    {
        $command = [\PHP_BINARY, $this->binary, 'analyse', '-c', $config, '--error-format=json', '--no-progress', '--memory-limit=-1'];
        if (null !== $autoloadFile) {
            $command[] = '--autoload-file='.$autoloadFile;
        }

        // PHPStan exits 1 when it reports errors.
        $output = $this->process->run($command, $workingDirectory, [0, 1]);

        return self::read($output);
    }

    /**
     * @return list<Finding>
     */
    public static function read(string $output): array
    {
        /** @var array{files: array<string, array{messages: list<array{message: string, line?: int|null, identifier?: string}>}>, errors: list<string>} $report */
        $report = json_decode($output, true, flags: \JSON_THROW_ON_ERROR);

        foreach ($report['errors'] as $error) {
            fwrite(\STDERR, \sprintf("PHPStan error outside any file, left out of the comparison: %s\n", $error));
        }

        $findings = [];
        foreach ($report['files'] as $file => $data) {
            // A trait's errors are keyed per class it is analysed for: "Foo.php (in context of class Bar)".
            $file = (string) preg_replace('/ \(in context of .+\)$/', '', $file);
            foreach ($data['messages'] as $message) {
                $findings[] = new Finding(realpath($file) ?: $file, $message['line'] ?? 0, $message['identifier'] ?? '', $message['message']);
            }
        }

        return $findings;
    }
}
