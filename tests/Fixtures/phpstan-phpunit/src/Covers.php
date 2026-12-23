<?php

declare(strict_types=1);

namespace Fixture;

use PHPUnit\Framework\TestCase;

/**
 * @covers \Fixture\Nowhere
 * @covers \Fixture\Mailer
 * @covers \Fixture\Service
 * @covers\Fixture\Service
 */
final class CoversTest extends TestCase
{
    /**
     * @covers \Fixture\Service
     * @covers \Fixture\Service::missing
     * @covers
     */
    public function testCovers(): void
    {
        self::assertGreaterThan(0, random_int(0, 1));
    }

    /**
     * @dataProvider\rows
     * @dataProvider missing
     */
    public function testAnnotation(): void
    {
        self::assertGreaterThan(0, random_int(0, 1));
    }
}
