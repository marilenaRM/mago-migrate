<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Extension;

use MagoMigrate\Extension\Rule\StaticAccess;
use PHPUnit\Framework\TestCase;

final class StaticAccessTest extends TestCase
{
    public function testRejectsAnInvalidIgnorePatternUpFront(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new StaticAccess(ignorePattern: '^create');
    }
}
