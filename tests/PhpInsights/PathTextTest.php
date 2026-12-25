<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\PhpInsights;

use MagoMigrate\PhpInsights\PathText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PathTextTest extends TestCase
{
    #[DataProvider('texts')]
    public function testText(string $text, ?string $glob): void
    {
        self::assertSame($glob, PathText::toGlob($text));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function texts(): iterable
    {
        yield 'a name' => ['config', '**/*config*'];
        yield 'a directory' => ['src/Foo/', '**/*src/Foo/*'];
        yield 'a file' => ['src/Foo.php', '**/*src/Foo.php'];
        yield 'text between two dots' => ['.phpstorm.meta.php', '**/*.phpstorm.meta.php'];
        yield 'a regular expression' => ['#^src/(A|B)#', null];
        yield 'one with a modifier' => ['/Foo$/i', null];
    }

    public function testTextNoPathHolds(): void
    {
        self::assertTrue(PathText::isIgnored('./src/Foo', '/app'));
        self::assertTrue(PathText::isIgnored('/app/src/Foo', '/app'));
        self::assertFalse(PathText::isIgnored('src/Foo', '/app'));
        self::assertFalse(PathText::isIgnored('/Foo', '/app'));
        self::assertFalse(PathText::isIgnored('.phpstorm.meta.php', '/app'));
    }

    public function testEachPathHasItsGlobs(): void
    {
        $globs = PathText::excludes(['var'], ['.', 'lib']);

        self::assertContains('./**/tests/**', $globs);
        self::assertContains('./**/*var*', $globs);
        self::assertContains('lib/**/*var*', $globs);
        self::assertSame([], array_filter($globs, static fn (string $glob): bool => str_starts_with($glob, '**')));
    }
}
