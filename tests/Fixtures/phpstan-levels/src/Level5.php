<?php

declare(strict_types=1);

namespace Fixture\Levels;

final class Level5
{
    public function arguments(): void
    {
        $this->takesInt('three');
        strlen(4);
    }

    public function takesInt(int $value): int
    {
        return $value;
    }
}
