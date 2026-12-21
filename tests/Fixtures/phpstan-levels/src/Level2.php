<?php

declare(strict_types=1);

namespace Fixture\Levels;

final class Point
{
    public int $x = 0;
}

final class Level2
{
    public function onOther(Point $point): void
    {
        $point->move();
        echo $point->y;
        Point::create();
    }
}
