<?php

declare(strict_types=1);

namespace MagoMigrate\PhpInsights;

/**
 * What a PHP Insights configuration amounts to, once its preset is expanded.
 */
final readonly class Config
{
    /**
     * @param list<Insight>             $insights
     * @param list<string>              $paths        absolute
     * @param list<string>              $excludes     text PHP Insights looks for in the paths, or regular expressions
     * @param list<string>              $files        the files PHP Insights checks, absolute
     * @param string                    $commonPath   what PHP Insights takes off the files it reports
     * @param array<string, int|string> $requirements the scores a run must reach
     * @param string                    $indent       what fixers indent with
     * @param string|null               $composer     the composer.json the preset is guessed from
     */
    public function __construct(
        public string $preset,
        public array $insights,
        public array $paths = [],
        public array $excludes = [],
        public array $files = [],
        public string $commonPath = '',
        public array $requirements = [],
        public string $indent = '    ',
        public ?string $composer = null,
    ) {
    }
}
