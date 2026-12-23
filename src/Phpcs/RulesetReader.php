<?php

declare(strict_types=1);

namespace MagoMigrate\Phpcs;

use MagoMigrate\Parity\ProcessRunner;

/**
 * Reads a ruleset through the project's own PHP_CodeSniffer: it expands the standards the ruleset
 * includes, finds those Composer installed, and applies exclusions and properties in its own order.
 */
final readonly class RulesetReader
{
    /**
     * @param string $phpcs PHP_CodeSniffer's binary
     */
    public function __construct(
        private string $phpcs,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param string $source a ruleset file, or standard names such as `PSR12` or `PSR12,Squiz`
     */
    public function read(string $source): Ruleset
    {
        $file = is_file($source) ? (string) realpath($source) : null;
        $output = $this->process->run(
            [\PHP_BINARY, __DIR__.'/dump-ruleset.php', self::autoload($this->phpcs), $file ?? $source],
            null === $file ? (string) getcwd() : \dirname($file),
        );
        // PHP_CodeSniffer, or a standard, may print notices first.
        $start = strrpos($output, '{"name":');
        if (false === $start) {
            throw new \RuntimeException(\sprintf("PHP_CodeSniffer could not read %s:\n%s", $source, $output));
        }

        /** @var array{sniffs: array<string, array{properties: array<string, mixed>, defaults: array<string, mixed>, ignore: list<string>, include: list<string>}>, severities: array<string, int>, excludes: list<string>, errorSeverity: int, warningSeverity: int} $ruleset */
        $ruleset = json_decode(substr($output, $start), true, flags: \JSON_THROW_ON_ERROR);
        // A message below both thresholds is never shown.
        $threshold = min(array_filter([$ruleset['errorSeverity'], $ruleset['warningSeverity']]) ?: [5]);

        $sniffs = [];
        foreach ($ruleset['sniffs'] as $code => $settings) {
            $silenced = [];
            $shown = [];
            foreach ($ruleset['severities'] as $message => $severity) {
                if (str_starts_with($message, $code.'.')) {
                    $name = substr($message, \strlen($code) + 1);
                    $severity < $threshold ? $silenced[] = $name : $shown[] = $name;
                }
            }
            // Referring to one message turns the rest of its sniff off.
            $onlyMessages = ($ruleset['severities'][$code] ?? 5) < $threshold;
            if ($onlyMessages && [] === $shown) {
                continue;
            }
            $sniffs[] = new Sniff($code, $settings['properties'], $settings['defaults'], $silenced, $onlyMessages ? $shown : null, $settings['ignore'], $settings['include']);
        }

        return new Ruleset(
            null === $file ? $source : basename($file),
            $sniffs,
            $ruleset['excludes'],
            null === $file ? [] : self::paths($file),
            0 !== $ruleset['warningSeverity'],
        );
    }

    /**
     * PHP_CodeSniffer's autoloader, from its binary: Composer's `vendor/bin/phpcs`, or a checkout's `bin/phpcs`.
     */
    private static function autoload(string $phpcs): string
    {
        $bin = \dirname(realpath($phpcs) ?: $phpcs);
        foreach ([$bin.'/../squizlabs/php_codesniffer/autoload.php', $bin.'/../autoload.php'] as $candidate) {
            // Composer's own vendor/autoload.php is no use: PHP_CodeSniffer has its autoloader.
            if (is_file($candidate) && str_contains((string) file_get_contents($candidate), 'PHP_CodeSniffer')) {
                return $candidate;
            }
        }

        throw new \RuntimeException(\sprintf('No PHP_CodeSniffer sources found from %s: install squizlabs/php_codesniffer with Composer, a phar cannot be read.', $phpcs));
    }

    /**
     * @return list<string>
     */
    private static function paths(string $file): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->load($file);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $paths = [];
        foreach ((new \DOMXPath($document))->query("/*[local-name()='ruleset']/*[local-name()='file']") ?: [] as $element) {
            $path = trim((string) $element->nodeValue);
            $path = str_starts_with($path, '/') ? $path : \dirname($file).'/'.$path;
            $paths[] = realpath($path) ?: $path;
        }

        return $paths;
    }
}
