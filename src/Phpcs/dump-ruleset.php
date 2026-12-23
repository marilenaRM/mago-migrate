<?php

declare(strict_types=1);

/*
 * Prints, as JSON, what a PHP_CodeSniffer ruleset amounts to once PHP_CodeSniffer has read it:
 * RulesetReader runs this file with the project's own PHP_CodeSniffer, which knows the standards
 * installed there and may be another version than mago-migrate's.
 *
 * Usage: php dump-ruleset.php <PHP_CodeSniffer's autoload.php> <ruleset file or standard names>
 */

/** @var array{string, string, string} $arguments */
$arguments = $_SERVER['argv'];
[, $autoload, $standard] = $arguments;

// What bin/phpcs defines before it builds these objects.
define('PHP_CODESNIFFER_CBF', false);
define('PHP_CODESNIFFER_VERBOSITY', 0);

require $autoload;

// Loading it defines the token constants sniffs use.
class_exists('PHP_CodeSniffer\Util\Tokens');
// A path, any: without one, PHP_CodeSniffer waits for code on its standard input. It hides the <file> elements.
$config = new PHP_CodeSniffer\Config(['--standard='.$standard, __DIR__]);
$ruleset = new PHP_CodeSniffer\Ruleset($config);

$sniffs = [];
foreach ($ruleset->sniffCodes as $code => $class) {
    $sniff = $ruleset->sniffs[$class];
    // v3 sniffs say which languages they read.
    $properties = array_diff_key(get_object_vars($sniff), ['supportedTokenizers' => true]);
    $defaults = array_intersect_key((new ReflectionClass($sniff))->getDefaultProperties(), $properties);
    $sniffs[$code] = [
        'properties' => (object) $properties,
        'defaults' => (object) $defaults,
        'ignore' => array_keys($ruleset->getIgnorePatterns($code)),
        'include' => array_keys($ruleset->getIncludePatterns($code)),
    ];
}

$severities = [];
foreach ($ruleset->ruleset as $code => $settings) {
    if (is_array($settings) && is_numeric($settings['severity'] ?? null)) {
        $severities[$code] = (int) $settings['severity'];
    }
}

$excludes = [];
foreach ($ruleset->getIgnorePatterns() as $pattern => $type) {
    // The patterns of one rule are listed under its code, as an array.
    if (is_string($type)) {
        $excludes[] = (string) $pattern;
    }
}

echo json_encode([
    'name' => $ruleset->name,
    'sniffs' => (object) $sniffs,
    'severities' => (object) $severities,
    'excludes' => $excludes,
    'errorSeverity' => $config->errorSeverity,
    'warningSeverity' => $config->warningSeverity,
    'tabWidth' => $config->tabWidth,
], JSON_PARTIAL_OUTPUT_ON_ERROR);
