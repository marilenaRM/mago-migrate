<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * What one run of PHP_CodeSniffer or Twig-CS-Fixer reports.
 */
final readonly class SourceRun
{
    /**
     * @param list<string>          $files    the files checked, absolute
     * @param list<Finding>         $findings one per message, the sniff's code or the rule's name as check, on absolute paths
     * @param array<string, string> $aborted  files a tool could not check => why, a sentence without its full stop
     */
    public function __construct(
        public array $files,
        public array $findings,
        public array $aborted = [],
    ) {
    }
}
