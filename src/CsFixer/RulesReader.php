<?php

declare(strict_types=1);

namespace MagoMigrate\CsFixer;

use PhpCsFixer\ConfigInterface;
use PhpCsFixer\Fixer\ConfigurableFixerInterface;
use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerFactory;
use PhpCsFixer\RuleSet\RuleSet;

/**
 * Reads a PHP-CS-Fixer configuration file, or a rule list as given to `--rules`
 * (`@Symfony,-yoda_style`), and expands its rule sets the way PHP-CS-Fixer does.
 *
 * PHP-CS-Fixer must be installed: its own classes resolve the sets and the fixers' defaults.
 */
final class RulesReader
{
    /** @var array<string, ConfigInterface> PHP declares a configuration's functions and classes once: it is loaded once */
    private array $configs = [];

    /**
     * @param string|null $workingDirectory where PHP-CS-Fixer runs, which relative paths in the configuration's finder start from
     */
    public function __construct(private readonly ?string $workingDirectory = null)
    {
    }

    public function read(string $source): Rules
    {
        self::requirePhpCsFixer();

        if (is_file($source)) {
            $config = $this->config($source);

            return $this->rules(basename($source), $config->getRules(), $config->getRiskyAllowed(), $config->getIndent(), $config->getLineEnding());
        }

        return $this->rules($source, self::ruleList($source), true);
    }

    /**
     * @return list<string>|null the files the configuration's finder lists, or null for a rule list, which has none
     */
    public function files(string $source): ?array
    {
        if (!is_file($source)) {
            return null;
        }

        $finder = $this->config($source)->getFinder();

        // A finder keeps relative directories as written, and resolves them when it is iterated.
        return $this->inWorkingDirectory(static function () use ($finder): array {
            $files = [];
            foreach ($finder as $file) {
                $files[] = (string) ($file->getRealPath() ?: $file->getPathname());
            }

            return $files;
        });
    }

    private static function requirePhpCsFixer(): void
    {
        if (!class_exists(RuleSet::class)) {
            throw new \RuntimeException('PHP-CS-Fixer is not installed: run `composer require --dev friendsofphp/php-cs-fixer`.');
        }
    }

    private function config(string $file): ConfigInterface
    {
        self::requirePhpCsFixer();

        $key = realpath($file) ?: $file;
        if (isset($this->configs[$key])) {
            return $this->configs[$key];
        }

        $config = $this->inWorkingDirectory(static fn (): mixed => require $key);
        if (!$config instanceof ConfigInterface) {
            throw new \InvalidArgumentException(\sprintf('%s does not return a PHP-CS-Fixer configuration.', $file));
        }

        return $this->configs[$key] = $config;
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private function inWorkingDirectory(callable $callback): mixed
    {
        $cwd = getcwd();
        if (null !== $this->workingDirectory) {
            chdir($this->workingDirectory);
        }

        try {
            return $callback();
        } finally {
            if (false !== $cwd) {
                chdir($cwd);
            }
        }
    }

    /**
     * @return array<string, bool> a `--rules` list as PHP-CS-Fixer reads it: a leading `-` disables
     */
    public static function ruleList(string $source): array
    {
        $rules = [];
        foreach (array_filter(array_map(trim(...), explode(',', $source))) as $rule) {
            $rules[ltrim($rule, '-')] = !str_starts_with($rule, '-');
        }

        return $rules;
    }

    /**
     * @param array<string, array<string, mixed>|bool> $rules
     */
    private function rules(string $source, array $rules, bool $riskyAllowed, string $indent = '    ', string $lineEnding = "\n"): Rules
    {
        $factory = new FixerFactory();
        $factory->registerBuiltInFixers();
        $builtIn = [];
        foreach ($factory->getFixers() as $fixer) {
            $builtIn[$fixer->getName()] = $fixer;
        }

        $fixers = [];
        $unsupported = [];
        foreach ((new RuleSet($rules))->getRules() as $name => $options) {
            $fixer = $builtIn[$name] ?? null;
            if (null === $fixer) {
                $unsupported[] = $name;

                continue;
            }

            if ($fixer->isRisky() && !$riskyAllowed) {
                throw new \InvalidArgumentException(\sprintf('The rules contain the risky fixer "%s" but do not allow risky fixers: PHP-CS-Fixer refuses to run them.', $name));
            }

            $fixers[$name] = $this->options($fixer, \is_array($options) ? $options : []);
        }

        return new Rules($source, $fixers, $riskyAllowed, $indent, $lineEnding, $unsupported);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function options(FixerInterface $fixer, array $options): array
    {
        if (!$fixer instanceof ConfigurableFixerInterface) {
            return [];
        }

        /** @var array<string, mixed> */
        return $fixer->getConfigurationDefinition()->resolve($options);
    }
}
