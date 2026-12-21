<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

/**
 * A hierarchy that knows no class: it only tells which collectors a hierarchy makes readable.
 */
final class NoHierarchy implements Hierarchy
{
    public function inherits(string $class): array
    {
        return [];
    }
}
