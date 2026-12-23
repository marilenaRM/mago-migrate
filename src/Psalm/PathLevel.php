<?php

declare(strict_types=1);

namespace MagoMigrate\Psalm;

/**
 * An `<errorLevel type="…">` of an issue handler: the level an issue has in some files and directories.
 */
final readonly class PathLevel
{
    /**
     * @param list<string> $paths absolute
     */
    public function __construct(
        public string $level,
        public array $paths,
    ) {
    }

    public function covers(string $path): bool
    {
        return self::contains($this->paths, $path);
    }

    /**
     * @param list<string> $paths
     */
    public static function contains(array $paths, string $path): bool
    {
        foreach ($paths as $candidate) {
            if ($path === $candidate || str_starts_with($path, rtrim($candidate, '/').'/')) {
                return true;
            }
        }

        return false;
    }
}
