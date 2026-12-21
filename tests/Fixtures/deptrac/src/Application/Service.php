<?php

namespace App\Application;

use Acme\Lib\Client;
use App\Domain\Model;
use App\Infra\Db;

final class Service
{
    public function run(Model $model): Db
    {
        Client::connect();

        return new Db($model);
    }
}
