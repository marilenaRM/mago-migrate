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
}
