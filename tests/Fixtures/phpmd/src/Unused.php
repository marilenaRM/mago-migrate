<?php

declare(strict_types=1);

namespace Fixtures;

final class Unused
{
    private int $unusedField = 1;
    private int $usedField = 2;

    public function run(int $unusedParam, int $usedParam): int
    {
        return $this->used() + $this->usedField + $usedParam;
    }

    private function used(): int
    {
        return 1;
    }

    private function unusedMethod(): int
    {
        return 2;
    }
}
