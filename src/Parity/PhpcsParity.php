<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * PHP_CodeSniffer set against Mago: findings for the sniffs lint rules take over, and what is left
 * to report after `mago fmt` for those the formatter does.
 */
final readonly class PhpcsParity
{
    /**
     * @param int                                      $files        files PHP_CodeSniffer checked
     * @param list<Comparison>                         $comparisons  lint rules, and the sniffs Mago has nothing for
     * @param array<string, array{int, list<Finding>}> $formatted    sniff => findings before, and those after; sniffs with neither left out
     * @param list<string>                             $changedFiles files `mago fmt` rewrites, relative to the workspace
     * @param array<string, string>                    $aborted      files left out, as PHP_CodeSniffer stopped checking them on an error => its message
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
