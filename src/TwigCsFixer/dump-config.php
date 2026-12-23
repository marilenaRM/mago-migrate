<?php

declare(strict_types=1);

/*
 * Prints, as JSON, what a Twig-CS-Fixer configuration amounts to: ConfigReader runs this file with
 * the project's own Twig-CS-Fixer and autoloader, in the directory Twig-CS-Fixer is run from.
 *
 * Usage: php dump-config.php <Composer's autoload.php> <configuration file, or an empty string> [<path>...]
 */

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $autoload, $file] = $arguments;
$paths = array_slice($arguments, 3);

require $autoload;

$config = (new TwigCsFixer\Config\ConfigResolver((string) getcwd()))->resolveConfig($paths, '' === $file ? null : $file, true);
$finder = $config->getFinder();

// Absolute, but not through links: Mago names a linked template by the link. Out of the current directory, the real path.
$absolute = static function (string $path): string|false {
    $current = (string) getcwd();
    $parts = [];
    foreach (explode('/', str_starts_with($path, '/') ? $path : $current.'/'.$path) as $part) {
        if ('..' === $part) {
            array_pop($parts);
        } elseif ('' !== $part && '.' !== $part) {
            $parts[] = $part;
        }
    }
    $plain = '/'.implode('/', $parts);

    return ($plain === $current || str_starts_with($plain, $current.'/')) && file_exists($plain) ? $plain : realpath($path);
};

$files = [];
foreach ($finder as $found) {
    $files[] = $absolute($found->getPathname());
}

$directories = $paths;
if ([] === $paths) {
    /** @var list<string> $directories */
    $directories = (new ReflectionProperty(Symfony\Component\Finder\Finder::class, 'dirs'))->getValue($finder);
}

// The directories the finder goes into, whatever it asks of the files there.
$entered = [];
if ([] !== (new ReflectionProperty(Symfony\Component\Finder\Finder::class, 'dirs'))->getValue($finder)) {
    $walker = (clone $finder)->directories();
    foreach (['names', 'notNames', 'filters', 'depths', 'sizes', 'dates', 'iterators', 'contains', 'notContains', 'paths'] as $property) {
        (new ReflectionProperty(Symfony\Component\Finder\Finder::class, $property))->setValue($walker, []);
    }
    foreach ($walker as $found) {
        $entered[] = $absolute($found->getPathname());
    }
}

$ruleset = $config->getRuleset();
$running = $ruleset->getRules();
// Unless the configuration allows them, the rules that fix nothing are dropped.
$rules = [];
foreach ($ruleset->allowNonFixableRules()->getRules() as $rule) {
    $rules[] = [
        'class' => $rule::class,
        'options' => (object) ($rule instanceof TwigCsFixer\Rules\ConfigurableRuleInterface ? $rule->getConfiguration() : []),
        'runs' => in_array($rule, $running, true),
    ];
}

echo json_encode([
    'twig' => Twig\Environment::VERSION,
    'rules' => $rules,
    'directories' => array_values(array_filter(array_map($absolute, $directories), is_string(...))),
    'entered' => array_values(array_unique(array_filter($entered, is_string(...)))),
    'files' => array_values(array_unique(array_filter($files, is_string(...)))),
], JSON_THROW_ON_ERROR);
