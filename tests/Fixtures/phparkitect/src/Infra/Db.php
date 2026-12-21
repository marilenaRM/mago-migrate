<?php

declare(strict_types=1);

namespace App\Infra;

class Db
{
    /** @var list<string> */
    public static array $tables = [];

    public function write(array $tables): void
    {
    }
}
