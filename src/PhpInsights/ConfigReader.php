<?php

declare(strict_types=1);

namespace MagoMigrate\PhpInsights;

use MagoMigrate\Parity\ProcessRunner;
use MagoMigrate\Phpcs\Sniff;

/**
 * Reads a configuration through the project's own PHP Insights: it expands the preset, and its
 * PHP_CodeSniffer and PHP-CS-Fixer give the checks' options.
 */
final readonly class ConfigReader
{
    /** PHP Insights' own classes; another one is the project's. */
    private const string OWN = 'NunoMaduro\PhpInsights\Domain\\';

    /**
     * @param string $phpInsights PHP Insights' binary
     */
    public function __construct(
        private string $phpInsights,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param string|null  $file      null for the defaults, which depend on the packages the project requires
     * @param string       $workspace where PHP Insights runs
     * @param list<string> $paths     relative to it, or absolute; the workspace when empty
     */
    public function read(?string $file, string $workspace, array $paths = []): Config
    {
        $file = null === $file ? '' : (realpath($file) ?: throw new \InvalidArgumentException(\sprintf('%s does not exist.', $file)));
        $composer = is_file($workspace.'/composer.json') ? $workspace.'/composer.json' : '';
        $output = $this->process->run([\PHP_BINARY, __DIR__.'/dump-config.php', $this->autoload(), $file, $composer, ...$paths], $workspace);
        // The configuration may print something first.
        $start = strrpos($output, '{"preset":');
        if (false === $start) {
            throw new \RuntimeException("PHP Insights' configuration could not be read:\n".$output);
        }

        /** @var array{preset: string, composer: string, insights: list<array{class: string, kind: string, code?: string, options: array<string, mixed>, defaults?: array<string, mixed>, excludes: list<string>, indent?: string|null, fixers?: array<string, array<string, mixed>>}>, paths: list<string>, commonPath: string, excludes: list<string>, requirements: array<string, int|string>, files: list<string>} $config */
        $config = json_decode(substr($output, $start), true, flags: \JSON_THROW_ON_ERROR);
        sort($config['files']);

        $indent = '    ';
        $insights = [];
        foreach ($config['insights'] as $insight) {
            $indent = $insight['indent'] ?? $indent;
            $own = str_starts_with($insight['class'], self::OWN);
            $name = $own ? substr((string) strrchr($insight['class'], '\\'), 1) : $insight['code'] ?? $insight['class'];
            $insights[] = new Insight(
                $name,
                $insight['class'],
                $insight['options'],
                $insight['excludes'],
                'sniff' === $insight['kind'] && !$own ? new Sniff($name, $insight['options'], $insight['defaults'] ?? []) : null,
                $insight['fixers'] ?? [],
            );
        }

        return new Config($config['preset'], $insights, $config['paths'], $config['excludes'], $config['files'], $config['commonPath'], $config['requirements'], $indent, '' === $config['composer'] ? null : $config['composer']);
    }

    /**
     * Composer's autoloader, from `vendor/bin/phpinsights`, the package's own `bin/` or a checkout's.
     */
    private function autoload(): string
    {
        $bin = \dirname(realpath($this->phpInsights) ?: $this->phpInsights);
        foreach ([$bin.'/../autoload.php', $bin.'/../../../autoload.php', $bin.'/../vendor/autoload.php'] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        throw new \RuntimeException(\sprintf('No autoloader found from %s: install nunomaduro/phpinsights with Composer.', $this->phpInsights));
    }
}
