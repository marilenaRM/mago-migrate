<?php

declare(strict_types=1);

namespace Fixtures;

final class snake_class
{
    public const lowerConstant = 1;
    public const UPPER_CONSTANT = 2;

    public int $snake_property = 1;
    public int $camelProperty = 2;

    public function snake_method(int $snake_param, int $camelParam): int
    {
        $snake_variable = $snake_param + $camelParam;
        $camelVariable = $snake_variable;

        return $camelVariable;
    }
}

class Legacy
{
    public function Legacy()
    {
    }
}
