<?php

declare(strict_types=1);

namespace MagoMigrate\TwigCsFixer;

use MagoMigrate\Parity\ProcessRunner;

/**
 * Reads a configuration through the project's own Twig-CS-Fixer: it is PHP code, which may use the
 * project's classes, and the standards it names differ from one version to another.
 */
final readonly class ConfigReader
{
    /**
     * @param string $twigCsFixer Twig-CS-Fixer's binary
     */
    public function __construct(
        private string $twigCsFixer,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param string|null  $file      the configuration; null for the workspace's, or Twig-CS-Fixer's defaults without one
     * @param string       $workspace where Twig-CS-Fixer runs: the finder's relative paths start there
     * @param list<string> $paths     instead of the finder's
     */
    public function read(?string $file, string $workspace, array $paths = []): Config
    {
        $file = null === $file ? '' : (realpath($file) ?: throw new \InvalidArgumentException(\sprintf('%s does not exist.', $file)));
        $output = $this->process->run([\PHP_BINARY, __DIR__.'/dump-config.php', $this->autoload(), $file, ...$paths], $workspace);
        // The configuration may print something first.
        $start = strrpos($output, '{"twig":');
        if (false === $start) {
            throw new \RuntimeException("Twig-CS-Fixer's configuration could not be read:\n".$output);
        }

        /** @var array{twig: string, rules: list<array{class: string, options: array<string, mixed>, runs: bool}>, directories: list<string>, entered: list<string>, files: list<string>} $config */
        $config = json_decode(substr($output, $start), true, flags: \JSON_THROW_ON_ERROR);
        sort($config['files']);

        return new Config(
            array_map(static fn (array $rule): Rule => new Rule($rule['class'], $rule['options'], $rule['runs']), $config['rules']),
            $config['directories'],
            $config['files'],
            $config['twig'],
            $config['entered'],
        );
    }

    /**
     * Composer's autoloader, from `vendor/bin/twig-cs-fixer`, the package's own `bin/` or a checkout's.
     */
    private function autoload(): string
    {
        $bin = \dirname(realpath($this->twigCsFixer) ?: $this->twigCsFixer);
        foreach ([$bin.'/../autoload.php', $bin.'/../../../autoload.php', $bin.'/../vendor/autoload.php'] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        throw new \RuntimeException(\sprintf('No autoloader found from %s: install vincentlanglet/twig-cs-fixer with Composer, a phar cannot be read.', $this->twigCsFixer));
    }
}
