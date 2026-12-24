<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\SourceLocation;

/**
 * What Mago's metadata does not carry, read from the files: the worker runs in the project's directory.
 */
final class Source
{
    /** @var array{string, string}|null the last file read, and its contents */
    private static ?array $last = null;

    public static function text(SourceLocation $location): string
    {
        return substr(self::contents((string) $location->file), $location->span->start, $location->span->end - $location->span->start);
    }

    /** The docblock right before a declaration. */
    public static function docblock(SourceLocation $location): string
    {
        $before = rtrim(substr(self::contents((string) $location->file), 0, $location->span->start));
        $start = str_ends_with($before, '*/') ? strrpos($before, '/**') : false;

        return false === $start ? '' : substr($before, $start);
    }

    private static function contents(string $file): string
    {
        if ($file !== (self::$last[0] ?? null)) {
            self::$last = [$file, is_file($file) ? (string) file_get_contents($file) : ''];
        }

        return self::$last[1];
    }
}
