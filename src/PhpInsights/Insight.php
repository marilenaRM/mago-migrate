<?php

declare(strict_types=1);

namespace MagoMigrate\PhpInsights;

use MagoMigrate\Phpcs\Sniff;

/**
 * One check PHP Insights runs: a PHP_CodeSniffer sniff, a PHP-CS-Fixer fixer or a class of its own.
 */
final readonly class Insight
{
    /**
     * @param string                              $name     a sniff's code, a fixer's name, or the short name of PHP Insights' class
     * @param string                              $class    how PHP Insights' report names it
     * @param array<string, mixed>                $options  what the configuration sets for one of PHP Insights' own
     * @param list<string>                        $excludes files the configuration keeps it from: a path, or text to find in one
     * @param Sniff|null                          $sniff    for a sniff
     * @param array<string, array<string, mixed>> $fixers   for a fixer, the fixer => options it amounts to: several for one that PHP-CS-Fixer split since
     */
    public function __construct(
        public string $name,
        public string $class,
        public array $options = [],
        public array $excludes = [],
        public ?Sniff $sniff = null,
        public array $fixers = [],
    ) {
    }

    public function isFixer(): bool
    {
        return [] !== $this->fixers;
    }
}
