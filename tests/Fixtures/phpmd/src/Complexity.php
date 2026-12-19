<?php

declare(strict_types=1);

namespace Fixtures;

final class Complexity
{
    public function three(int $a): int
    {
        if (1 === $a) {
            return 1;
        }
        if (2 === $a) {
            return 2;
        }

        return 0;
    }

    public function four(int $a): int
    {
        if (1 === $a) {
            return 1;
        }
        if (2 === $a) {
            return 2;
        }
        if (3 === $a) {
            return 3;
        }

        return 0;
    }

    public function five(int $a, bool $b): int
    {
        if (1 === $a && $b) {
            return 1;
        }
        foreach ([1, 2] as $item) {
            $a += $item;
        }

        return $a > 3 ? 1 : 0;
    }

    public function longMethod(): int
    {
        $total = 0;
        $total += 1;
        $total += 2;
        $total += 3;
        $total += 4;
        $total += 5;
        $total += 6;
        $total += 7;

        return $total;
    }

    public function shortMethod(): int
    {
        $total = 0;
        $total += 1;
        $total += 2;
        $total += 3;
        $total += 4;
        $total += 5;

        return $total;
    }

    public function params(int $one, int $two, int $three): int
    {
        return $one + $two + $three;
    }

    public function tooManyParams(int $one, int $two, int $three, int $four): int
    {
        return $one + $two + $three + $four;
    }
}
