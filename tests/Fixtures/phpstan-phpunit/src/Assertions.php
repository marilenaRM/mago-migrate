<?php

declare(strict_types=1);

namespace Fixture;

final class AssertionsTest extends BaseTestCase
{
    protected function setUp(): void
    {
        $this->base = 2;
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->base = 3;
    }

    /** @return list<int> */
    private function values(): array
    {
        return [1, 2];
    }

    private function flag(): ?bool
    {
        return true;
    }

    private function label(): string
    {
        return 'a';
    }

    public function testAssertions(): void
    {
        self::assertSame(true, $this->flag());
        self::assertSame(false, $this->flag());
        self::assertSame(null, $this->flag());
        self::assertSame(2, \count($this->values()));
        self::assertSame(2, (new \ArrayObject([1, 2]))->count());
        self::assertEquals('a', $this->label());
        self::assertEquals($this->label(), $this->name());
        self::assertEquals(1, $this->label());
        self::assertEquals(true, $this->flag());
        self::assertEmpty($this->values());
        self::assertNotEmpty($this->values());
    }

    public static function helper(): void
    {
        self::assertSame(true, (bool) random_int(0, 1));
        self::assertEquals('a', (string) random_int(0, 1));
        self::assertEmpty((string) random_int(0, 1));
    }

    public function testNarrowed(): void
    {
        self::assertIsString($this->label());
        self::assertInstanceOf(\ArrayObject::class, new \ArrayObject());
    }
}
