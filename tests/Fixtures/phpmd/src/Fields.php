<?php

declare(strict_types=1);

namespace Fixtures;

final class ThreeFields
{
    public int $one = 1;
    public int $two = 2;
    public int $three = 3;
}

final class FourFields
{
    public int $one = 1;
    public int $two = 2;
    public int $three = 3;
    public int $four = 4;
}

final class ThreeMethods
{
    public function first(): void
    {
    }

    public function second(): void
    {
    }

    public function third(): void
    {
    }

    public function getValue(): int
    {
        return 1;
    }
}

final class FourMethods
{
    public function first(): void
    {
    }

    public function second(): void
    {
    }

    public function third(): void
    {
    }

    public function fourth(): void
    {
    }
}
