<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * What PHPMD reported, and the files it could not process: Mago's findings there have nothing to be compared with.
 */
final readonly class PhpmdReport
{
    /**
     * @param list<Finding> $findings
     * @param list<string>  $unprocessed their real paths, or the names PHPMD gave when the files are gone
     */
    public function __construct(
        public array $findings,
        public array $unprocessed = [],
    ) {
    }
}
