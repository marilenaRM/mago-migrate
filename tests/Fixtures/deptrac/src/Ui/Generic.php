<?php

namespace App\Ui;

use App\Infra\Db;

/**
 * Deptrac leaves template names out: this Db is the template, not App\Infra\Db.
 *
 * @template Db
 */
final class Generic
{
    /**
     * @param Db $value
     */
    public function hold(mixed $value): void
    {
    }
}
