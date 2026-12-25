<?php

declare(strict_types=1);

namespace App\Legacy;

trait Old
{
    public function run(string $code): void
    {
        eval($code);
    }
}
