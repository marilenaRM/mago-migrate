<?php

declare(strict_types=1);

namespace Fixture\Levels;

final class Level3
{
    private int $count = 0;

    public function wrongReturn(): int
    {
        return 'one';
    }

    public function wrongProperty(): void
    {
        $this->count = 'two';
    }
}
