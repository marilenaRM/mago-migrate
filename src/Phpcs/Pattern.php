<?php

declare(strict_types=1);

namespace MagoMigrate\Phpcs;

/**
 * PHP_CodeSniffer's file patterns: regular expressions looked for anywhere in a path, where `*`
 * stands for `.*`. Mago reads globs, matched against the whole relative path.
 */
final class Pattern
{
    /**
     * @return string|null null for a regular expression a glob cannot say
     */
    public static function toGlob(string $pattern): ?string
    {
        $glob = str_replace(['\\,', '\\.', '\\/', '.*'], [',', '.', '/', '*'], trim($pattern));
        if ('' === trim($glob, '*/') || 1 === preg_match('/[\\\\\[\](){}|^$+?]/', $glob)) {
            return null;
        }

        // `*/tests/*` and `/tests/` are any `tests` directory; `*.blade.php` any file ending so.
        $glob = 1 === preg_match('#^\*?/#', $glob) ? '**/'.ltrim($glob, '*/') : '**/'.$glob;
        if (str_ends_with($glob, '/') || str_ends_with($glob, '/*')) {
            return rtrim($glob, '*/').'/**';
        }

        // `tests`, without an extension, is found in the path of every file under such a directory.
        return str_contains(basename($glob), '.') || str_ends_with($glob, '*') ? $glob : $glob.'/**';
    }
}
