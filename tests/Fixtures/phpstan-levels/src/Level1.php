<?php

declare(strict_types=1);

namespace Fixture\Levels;

final class Level1
{
    public function maybe(bool $flag): int
    {
        if ($flag) {
            $value = 1;
        }

        return $value;
    }
}
