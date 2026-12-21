<?php

namespace App\Adapters;

use App\Infra\Db;
use App\Port\CachedPort;

// Deptrac records the interface CachedPort extends as implemented: the class is in layer Adapters.
final class CachedAdapter implements CachedPort
{
    public function db(Db $db): Db
    {
        return $db;
    }
}
