<?php

declare(strict_types=1);

namespace Fixture\Levels;

final class Level8
{
    public function nullable(?Point $point, ?int $value): int
    {
        echo $point->x;

        return $this->takesInt($value);
    }

    public function takesInt(int $value): int
    {
        return $value;
    }
}
