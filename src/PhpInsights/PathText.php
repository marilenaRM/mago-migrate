<?php

declare(strict_types=1);

namespace MagoMigrate\PhpInsights;

/**
 * PHP Insights' `exclude` entries: text Symfony's Finder looks for anywhere in a relative path, so
 * that `config` leaves out `src/config/` as well as `src/app-config.php`.
 */
final class PathText
{
    /** The directories PHP Insights never reads, whatever the configuration. */
    private const array ALWAYS_EXCLUDED = ['vendor', 'tests', 'Tests', 'test', 'Test'];

    /**
     * Mago also matches a glob against the absolute path: with a leading `**`, a project under
     * `/var/www` that excludes `var` would have no file left. So each glob starts at a checked path.
     *
     * @param list<string> $texts what the configuration excludes from every check, regular expressions left out
     * @param list<string> $paths the directories checked, relative to where Mago runs, or absolute
     *
     * @return list<string>
     */
    public static function excludes(array $texts, array $paths): array
    {
        $globs = [];
        foreach ($paths as $path) {
            foreach (self::ALWAYS_EXCLUDED as $directory) {
                $globs[] = $path.'/**/'.$directory.'/**';
            }
            // Nor these files, and hidden ones.
            $globs[] = $path.'/**/*.blade.php';
            $globs[] = $path.'/**/.*';
            foreach ($texts as $text) {
                $globs[] = $path.'/'.self::toGlob($text);
            }
        }

        return $globs;
    }

    /**
     * Whether PHP Insights finds the text in no path: they start neither with `./` nor with the project's directory.
     */
    public static function isIgnored(string $text, string $workspace): bool
    {
        return str_starts_with($text, './') || str_starts_with($text, $workspace.'/');
    }

    /**
     * @return string|null null for a regular expression. In Mago's globs, a `*` crosses directories
     */
    public static function toGlob(string $text): ?string
    {
        // Finder reads `/config/` and `#config#` as regular expressions.
        if (1 === preg_match('/^([^\w\s*?\\\\]).+\1[imsxuADUnSXJr]*$/', $text) || 1 === preg_match('/[*?\[\]{}\\\\]/', $text)) {
            return null;
        }

        return '**/*'.$text.(str_ends_with($text, '.php') ? '' : '*');
    }
}
