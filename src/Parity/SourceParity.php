<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * PHP_CodeSniffer or Twig-CS-Fixer set against Mago: findings for the rules lint rules take over, and what is left
 * to report after `mago fmt` for those the formatter does.
 */
final readonly class SourceParity
{
    /**
     * @param int                                      $files        files the source tool checked
     * @param list<Comparison>                         $comparisons  lint rules, and the rules Mago has nothing for
     * @param array<string, array{int, list<Finding>}> $formatted    rule => findings before, and those after; rules with neither left out
     * @param list<string>                             $changedFiles files the formatter rewrites, relative to the workspace
     * @param array<string, string>                    $aborted      files left out, as a tool could not check them => why
     */
    public function __construct(
        public int $files,
        public array $comparisons,
        public array $formatted,
        public array $changedFiles,
        public int $addedLines,
        public int $removedLines,
        public array $aborted = [],
    ) {
    }
}
