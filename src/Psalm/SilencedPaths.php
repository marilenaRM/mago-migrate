<?php

declare(strict_types=1);

namespace MagoMigrate\Psalm;

/**
 * Where a Mago code must be ignored. Psalm's levels nest: an issue suppressed in `src` may be an error
 * again in `src/Domain`. Mago's `ignore` only takes paths out, so what is left of `src` is listed
 * instead, by the outermost directories and files.
 */
final readonly class SilencedPaths
{
    /**
     * @param list<string> $paths      absolute; empty when nothing or everything is silenced
     * @param bool         $everywhere silenced in the whole project
     * @param bool         $listed     a silenced directory had to be written as a list of what it holds today
     */
    private function __construct(
        public array $paths,
        public bool $everywhere,
        public bool $listed,
    ) {
    }

    /**
     * @param list<string>           $roots      the project's files and directories
     * @param list<string>           $ignored    left out of the project
     * @param list<string>           $boundaries where $isError may change
     * @param \Closure(string): bool $isError    for a file, or for a directory that holds no boundary
     */
    public static function find(array $roots, array $ignored, array $boundaries, \Closure $isError): self
    {
        $paths = [];
        $everywhere = [] !== $roots;
        $listed = false;
        foreach ($roots as $root) {
            $silenced = self::walk($root, $ignored, $boundaries, $isError, $paths, $listed);
            if (true === $silenced) {
                $paths[] = $root;
            }
            $everywhere = $everywhere && false !== $silenced;
        }

        // Roots may overlap: src and src/Domain.
        return new self($everywhere ? [] : array_values(array_unique($paths)), $everywhere, $listed && !$everywhere);
    }

    /**
     * @param list<string>           $ignored
     * @param list<string>           $boundaries
     * @param \Closure(string): bool $isError
     * @param list<string>           $paths      the silenced paths under $path are added to it, unless the whole of $path is
     *
     * @return bool|null whether the whole of $path is silenced; null when it holds nothing to check
     */
    private static function walk(string $path, array $ignored, array $boundaries, \Closure $isError, array &$paths, bool &$listed): ?bool
    {
        if (PathLevel::contains($ignored, $path)) {
            return null;
        }
        $inside = array_filter($boundaries, static fn (string $boundary): bool => str_starts_with($boundary, rtrim($path, '/').'/') && file_exists($boundary));
        if ([] === $inside) {
            return !$isError($path);
        }

        $silenced = $partly = [];
        $whole = !$isError($path);
        foreach (scandir($path) ?: [] as $entry) {
            $child = rtrim($path, '/').'/'.$entry;
            if (\in_array($entry, ['.', '..'], true) || (!is_dir($child) && !str_ends_with($entry, '.php'))) {
                continue;
            }
            $result = self::walk($child, $ignored, $boundaries, $isError, $partly, $listed);
            if (true === $result) {
                $silenced[] = $child;
            } elseif (false === $result) {
                $whole = false;
            }
        }
        if ($whole) {
            return true;
        }

        $listed = $listed || !$isError($path);
        $paths = [...$paths, ...$partly, ...$silenced];

        return false;
    }
}
