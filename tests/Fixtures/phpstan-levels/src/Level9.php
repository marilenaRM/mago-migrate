<?php

declare(strict_types=1);

namespace Fixture\Levels;

final class Level9
{
    public function explicitMixed(mixed $value): int
    {
        $value->run();

        return $this->takesInt($value);
    }

    public function takesInt(int $value): int
    {
        return $value;
    }
}
