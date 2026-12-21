<?php

declare(strict_types=1);

namespace MagoMigrate\Arkitect;

use MagoMigrate\Mapping\Migration;

/**
 * A migration reading a recorded phparkitect-baseline.json, and what the user should know about
 * the recording.
 */
final readonly class RecordedBaseline
{
    /**
     * @param list<string> $warnings
     */
    public function __construct(
        public Migration $migration,
        public array $warnings = [],
    ) {
    }
}
