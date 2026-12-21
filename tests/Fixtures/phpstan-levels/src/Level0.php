<?php

declare(strict_types=1);

namespace Fixture\Levels;

abstract class AbstractShape
{
}

interface Drawable
{
}

final class Level0
{
    public const int SIDES = 4;

    public function unknownSymbols(): void
    {
        new MissingClass();
        missing_function();
        MissingHelper::run();
        echo MISSING_CONSTANT;
        echo self::MISSING_SIDES;
        echo $undefined;
    }

    public function instantiations(): void
    {
        new AbstractShape();
        new Drawable();
    }

    public function counts(): void
    {
        strlen('a', 'b');
        $this->takesTwo(1);
        $this->missingMethod();
        echo $this->missingProperty;
    }

    public function takesTwo(int $first, int $second): int
    {
        return $first + $second;
    }

    public function noReturn(bool $flag): int
    {
        if ($flag) {
            return 1;
        }
    }
}
