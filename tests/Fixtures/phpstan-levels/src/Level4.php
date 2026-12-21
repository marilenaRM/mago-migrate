<?php

declare(strict_types=1);

namespace Fixture\Levels;

final class Level4
{
    public function deadCode(int $value): int
    {
        if (\is_int($value)) {
            return $value;
        }

        return 0;
    }

    public function unreachable(): int
    {
        return 1;
        echo 'never';
    }

    public function identical(int $value): bool
    {
        return 'a' === $value;
    }

    public function notIdentical(int $value): bool
    {
        return 'a' !== $value;
    }

    public function identicalTrue(): bool
    {
        $value = 1;

        return 1 === $value;
    }
}
