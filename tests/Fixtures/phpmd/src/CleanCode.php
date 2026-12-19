<?php

declare(strict_types=1);

namespace Fixtures;

final class CleanCode
{
    public function __construct(bool $enabled)
    {
        echo $enabled;
    }

    public function flag(string $name, bool $strict = false): string
    {
        return $strict ? $name : '';
    }

    public function elses(int $value): int
    {
        if (1 === $value) {
            return 1;
        } elseif (2 === $value) {
            return 2;
        } else {
            return 3;
        }
    }

    public function assignments(array $rows): ?string
    {
        if ($row = array_shift($rows)) {
            return (string) $row;
        }

        while ($next = array_pop($rows)) {
            echo $next;
        }

        return null;
    }

    public function silenced(string $file): string|false
    {
        return @file_get_contents($file);
    }

    public function keys(): array
    {
        return ['same' => 1, 'other' => 2, 'same' => 3];
    }

    public function undefined(): string
    {
        return $missing;
    }

    public function imports(): \DateTimeImmutable
    {
        $error = new \Fixtures\Dependency\Thing();

        return new \DateTimeImmutable();
    }
}
