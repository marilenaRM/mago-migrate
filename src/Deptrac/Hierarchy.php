<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

/**
 * The inheritance Deptrac's extends, implements, inherits and uses collectors read.
 */
interface Hierarchy
{
    public const string EXTENDS = 'extends';

    public const string IMPLEMENTS = 'implements';

    public const string USES = 'uses';

    /**
     * Deptrac follows each edge of the analysed classes, transitively, and records an interface's
     * parents as implemented: a class implements the interfaces its own interfaces extend.
     *
     * @return list<array{string, string}> the edges reachable from the class, as [type, class name]
     */
    public function inherits(string $class): array;
}
