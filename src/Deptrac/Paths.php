<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

final class Paths
{
    /**
     * @param string $path an absolute path, as is $directory
     */
    public static function relative(string $directory, string $path): string
    {
        $from = array_values(array_filter(explode('/', $directory), static fn (string $part): bool => '' !== $part));
        $to = array_values(array_filter(explode('/', $path), static fn (string $part): bool => '' !== $part));
        $common = 0;
        while (isset($from[$common], $to[$common]) && $from[$common] === $to[$common]) {
            ++$common;
        }

        return implode('/', [...array_fill(0, \count($from) - $common, '..'), ...\array_slice($to, $common)]) ?: '.';
    }

    /**
     * A file as Mago names it in a baseline: relative to the workspace, or by its absolute path outside it.
     *
     * @param string $path an absolute path, as is $workspace
     */
    public static function inWorkspace(string $workspace, string $path): string
    {
        $prefix = rtrim($workspace, '/').'/';

        return str_starts_with($path, $prefix) ? substr($path, \strlen($prefix)) : $path;
    }

    /**
     * The files a tool leaves out, relative to its configuration's directory: a directory under it whose
     * PHP files are all left out becomes `directory/**`. Mago ignores a glob that climbs out of
     * its workspace, so files outside it are listed one by one.
     *
     * @param array<string, bool> $files whether each file is left out, by real path
     *
     * @return list<string>
     */
    public static function excludes(string $baseDirectory, array $files): array
    {
        $prefix = rtrim($baseDirectory, '/').'/';
        $directories = [];
        foreach ($files as $file => $excluded) {
            $directory = \dirname($file);
            while (str_starts_with($directory.'/', $prefix) && $directory.'/' !== $prefix) {
                $directories[$directory] = ($directories[$directory] ?? true) && $excluded;
                $directory = \dirname($directory);
            }
        }

        $excludes = [];
        foreach ($files as $file => $excluded) {
            if (!$excluded) {
                continue;
            }
            // The outermost directory left out whole.
            $covering = null;
            for ($directory = \dirname($file); isset($directories[$directory]); $directory = \dirname($directory)) {
                if ($directories[$directory]) {
                    $covering = $directory;
                }
            }
            $excludes[null === $covering ? Paths::relative($baseDirectory, $file) : Paths::relative($baseDirectory, $covering).'/**'] = true;
        }

        return array_keys($excludes);
    }
}
