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
$files = [];
foreach ($finder as $found) {
    $files[] = realpath($found->getPathname());
}

$directories = $paths;
if ([] === $paths) {
    /** @var list<string> $directories */
    $directories = (new ReflectionProperty(Symfony\Component\Finder\Finder::class, 'dirs'))->getValue($finder);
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
    'directories' => array_values(array_filter(array_map(realpath(...), $directories), is_string(...))),
    'files' => array_values(array_unique(array_filter($files, is_string(...)))),
], JSON_THROW_ON_ERROR);
