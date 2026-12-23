<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * What one run of PHP_CodeSniffer reports.
 */
final readonly class PhpcsRun
{
    /**
     * @param list<string>          $files    the files checked, absolute
     * @param list<Finding>         $findings one per message, the sniff's code as check, on absolute paths
     * @param array<string, string> $aborted  files it stopped checking on an error => its message
     */
    public function __construct(
        public array $files,
        public array $findings,
        public array $aborted = [],
    ) {
    }
}
