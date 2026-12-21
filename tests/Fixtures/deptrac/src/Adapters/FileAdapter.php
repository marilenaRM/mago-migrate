<?php

namespace App\Adapters;

use App\Infra\Db;
use App\Port\Port;

final class FileAdapter implements Port
{
    public function db(Db $db): Db
    {
        return $db;
    }
}
