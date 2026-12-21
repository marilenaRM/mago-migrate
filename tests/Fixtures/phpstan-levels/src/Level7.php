<?php

declare(strict_types=1);

namespace Fixture\Levels;

final class Level7
{
    public function union(int|Point $value): void
    {
        $value->move();
        $this->takesInt($this->intOrString());
    }

    public function intOrString(): int|string
    {
        return 1;
    }

    public function takesInt(int $value): int
    {
        return $value;
    }
}
