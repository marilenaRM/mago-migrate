<?php

namespace App\Infra;

use Acme\Lib\Client;
use App\Application\Service;
use App\Domain\Model;

#[\Attribute]
final class Db
{
    public function __construct(private Model $model, private ?Service $service = null)
    {
    }

    public function client(): Client
    {
        return new Client();
    }
}
