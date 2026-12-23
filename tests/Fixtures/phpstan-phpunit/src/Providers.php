<?php

declare(strict_types=1);

namespace Fixture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\RequiresPhp;
use PHPUnit\Framework\TestCase;

final class ProvidersTest extends TestCase
{
    #[DataProvider('missing')]
    public function testMissing(int $a): void
    {
        self::assertGreaterThan(0, $a);
    }

    #[DataProvider('hidden')]
    public function testHidden(int $a): void
    {
        self::assertGreaterThan(0, $a);
    }

    /** @return iterable<array{int}> */
    private static function hidden(): iterable
    {
        yield [1];
    }

    #[DataProvider('instance')]
    public function testInstance(int $a): void
    {
        self::assertGreaterThan(0, $a);
    }

    /** @return iterable<array{int}> */
    public function instance(): iterable
    {
        yield [1];
    }

    #[DataProvider('ROWS')]
    public function testCase(int $a): void
    {
        self::assertGreaterThan(0, $a);
    }

    /** @return iterable<array{int}> */
    public static function rows(): iterable
    {
        yield [1];
    }

    #[DataProvider('mismatch')]
    public function testMismatch(int $a): void
    {
        self::assertGreaterThan(0, $a);
    }

    /** @return iterable<mixed> */
    public static function mismatch(): iterable
    {
        yield ['a'];
        yield [];
        yield [1, 2];
    }

    #[DataProvider('short')]
    public function testShort(int $a, int $b): void
    {
        self::assertGreaterThan($b, $a);
    }

    /** @return iterable<mixed> */
    public static function short(): iterable
    {
        yield [1];
    }

    #[DataProvider('none')]
    public function testNone(int $a): void
    {
        self::assertGreaterThan(0, $a);
    }

    /** @return array<array{int}> */
    public static function none(): array
    {
        return [];
    }

    #[DataProviderExternal('Fixture\Nowhere', 'rows')]
    public function testExternal(int $a): void
    {
        self::assertGreaterThan(0, $a);
    }

    #[RequiresPhp('8.2')]
    public function testVersion(): void
    {
        self::assertGreaterThan(0, random_int(0, 1));
    }

    #[RequiresPhp('>= 8.2')]
    public function testIncompleteVersion(): void
    {
        self::assertGreaterThan(0, random_int(0, 1));
    }

    #[RequiresPhp('< 7.0.0')]
    public function testNeverVersion(): void
    {
        self::assertGreaterThan(0, random_int(0, 1));
    }
}

#[RequiresPhp('8.2')]
final class VersionedTest extends TestCase
{
    public function testNothing(): void
    {
        self::assertGreaterThan(0, random_int(0, 1));
    }
}
