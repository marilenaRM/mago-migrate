<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

/**
 * Files and directories, compared with the files as Mago names them: relative to the project's directory, where the worker runs.
 */
final readonly class Paths
{
    /** @var list<string> without a trailing slash; empty for the whole project */
    private array $paths;

    /**
     * @param list<string> $paths
     */
    public function __construct(array $paths)
    {
        $root = (string) getcwd().'/';
        $this->paths = array_map(static function (string $path) use ($root): string {
            $path = str_starts_with($path.'/', $root) ? substr($path, \strlen($root)) : $path;

            return rtrim((string) preg_replace('~^(\./)+|^\.$~', '', $path), '/');
        }, $paths);
    }

    public function contain(string $file): bool
    {
        return null !== $this->depth($file);
    }

    /** The length of the longest path the file is in; null when it is in none. */
    public function depth(string $file): ?int
    {
        $depth = null;
        foreach ($this->paths as $path) {
            if ('' === $path ? !str_starts_with($file, '/') : $file === $path || str_starts_with($file, $path.'/')) {
                $depth = max($depth ?? 0, \strlen($path));
            }
        }

        return $depth;
    }
}
