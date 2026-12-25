<?php

declare(strict_types=1);

/*
 * Prints, as JSON, what a PHP Insights configuration amounts to: ConfigReader runs this file with
 * the project's own PHP Insights, in the directory PHP Insights is run from.
 *
 * Usage: php dump-config.php <Composer's autoload.php> <configuration file, or an empty string> <composer.json, or an empty string> [<path>...]
 */

use NunoMaduro\PhpInsights\Application\Composer;
use NunoMaduro\PhpInsights\Application\ConfigResolver;
use NunoMaduro\PhpInsights\Application\Console\Definitions\AnalyseDefinition;
use NunoMaduro\PhpInsights\Application\Console\Formatters\PathShortener;
use NunoMaduro\PhpInsights\Application\PathResolver;
use NunoMaduro\PhpInsights\Domain\Contracts\HasInsights;
use NunoMaduro\PhpInsights\Domain\Kernel;
use NunoMaduro\PhpInsights\Domain\MetricsFinder;
use NunoMaduro\PhpInsights\Infrastructure\Repositories\LocalFilesRepository;
use PHP_CodeSniffer\Sniffs\Sniff;
use PHP_CodeSniffer\Util\Common;
use PhpCsFixer\AbstractProxyFixer;
use PhpCsFixer\Fixer\ConfigurableFixerInterface;
use PhpCsFixer\Fixer\FixerInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Finder\Finder;

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $autoload, $file, $composer] = $arguments;

require $autoload;

// As bin/phpinsights does: PHP_CodeSniffer would define it as a string.
defined('T_MATCH') || define('T_MATCH', 341);
Kernel::bootstrap();

/** @var array<string, mixed> $settings */
$settings = '' === $file ? [] : require $file;
$input = new ArrayInput(array_filter(['paths' => array_slice($arguments, 4), '--composer' => $composer]), AnalyseDefinition::get());
$config = ConfigResolver::resolve($settings, $input);

/**
 * A fixer PHP-CS-Fixer deprecated runs others in its place: those are the ones that count.
 *
 * @return array<string, array<string, mixed>>
 */
$fixers = static function (FixerInterface $fixer) use (&$fixers): array {
    if ($fixer instanceof AbstractProxyFixer) {
        /** @var array<string, FixerInterface> $proxies */
        $proxies = (new ReflectionProperty(AbstractProxyFixer::class, 'proxyFixers'))->getValue($fixer);

        return array_merge(...array_map($fixers, array_values($proxies)));
    }
    $options = [];
    if ($fixer instanceof ConfigurableFixerInterface) {
        $options = (new ReflectionProperty($fixer, 'configuration'))->getValue($fixer) ?? $fixer->getConfigurationDefinition()->resolve([]);
    }

    return [$fixer->getName() => $options];
};

$insights = [];
foreach (MetricsFinder::find() as $metricClass) {
    $metric = new $metricClass();
    $classes = [...($metric instanceof HasInsights ? $metric->getInsights() : []), ...$config->getAddedInsightsByMetric($metricClass)];
    foreach ($classes as $class) {
        if (in_array($class, $config->getRemoves(), true)) {
            continue;
        }
        $options = $config->getConfigForInsight($class);
        $excludes = array_values((array) ($options['exclude'] ?? []));
        unset($options['exclude']);
        $insight = ['class' => $class, 'kind' => 'own', 'options' => (object) $options, 'excludes' => $excludes];

        if (is_subclass_of($class, Sniff::class)) {
            $sniff = new $class();
            // PHP Insights sets the properties the sniff has, and ignores the rest.
            foreach ($options as $name => $value) {
                if (property_exists($sniff, $name)) {
                    $sniff->{$name} = $value;
                }
            }
            $properties = array_diff_key(get_object_vars($sniff), ['supportedTokenizers' => true]);
            try {
                $code = Common::getSniffCode($class);
            } catch (InvalidArgumentException) {
                $code = $class;
            }
            $insight = ['kind' => 'sniff', 'code' => $code, 'options' => (object) $properties, 'defaults' => (object) array_intersect_key((new ReflectionClass($sniff))->getDefaultProperties(), $properties)] + $insight;
        } elseif (is_subclass_of($class, FixerInterface::class)) {
            $fixer = new $class();
            $indent = $options['indent'] ?? null;
            unset($options['indent']);
            if ($fixer instanceof ConfigurableFixerInterface && [] !== $options) {
                $fixer->configure($options);
            }
            $insight = ['kind' => 'fixer', 'code' => $fixer->getName(), 'options' => (object) [], 'indent' => $indent, 'fixers' => array_map(static fn (array $values): object => (object) $values, $fixers($fixer))] + $insight;
        }
        $insights[$class] = $insight;
    }
}

// PHP Insights runs in this directory: `paths` in the configuration may be relative.
$paths = array_map(static fn (string $path): string => realpath($path) ?: $path, array_values($config->getPaths()));
if ('' === $composer) {
    // As ConfigResolver does.
    $composer = realpath(rtrim(PathResolver::resolve($input)[0], '/').'/composer.json') ?: '';
}

$files = [];
foreach ((new LocalFilesRepository(new Finder()))->within($config->getPaths(), $config->getExcludes())->getFiles() as $found) {
    $files[] = realpath($found->getPathname()) ?: $found->getPathname();
}

echo json_encode([
    'preset' => $settings['preset'] ?? ConfigResolver::guess('' === $composer ? new Composer([]) : Composer::fromPath($composer)),
    'insights' => array_values($insights),
    'composer' => $composer,
    'paths' => $paths,
    'commonPath' => PathShortener::extractCommonPath($paths),
    'excludes' => array_values($config->getExcludes()),
    'requirements' => (object) array_filter((array) ($settings['requirements'] ?? [])),
    'files' => array_values(array_unique($files)),
], JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
