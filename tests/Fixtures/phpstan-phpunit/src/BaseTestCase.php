<?php

declare(strict_types=1);

namespace Fixture;

use PHPUnit\Framework\TestCase;

abstract class BaseTestCase extends TestCase
{
    protected int $base = 0;

    protected function setUp(): void
    {
        $this->base = 1;
    }

    protected function tearDown(): void
    {
        $this->base = 0;
    }
}
