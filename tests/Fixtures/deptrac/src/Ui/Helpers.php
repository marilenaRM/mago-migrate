<?php

namespace App\Ui;

final class Helpers
{
    public static function db(): \App\Infra\Db
    {
        return new \App\Infra\Db(new \App\Domain\Model());
    }
}
