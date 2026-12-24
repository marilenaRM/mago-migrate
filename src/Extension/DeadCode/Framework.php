<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

/**
 * What a framework or a library uses of the project, as one of dead-code-detector's usage providers tells PHPStan.
 */
interface Framework
{
    public function mark(Roots $roots): void;
}
