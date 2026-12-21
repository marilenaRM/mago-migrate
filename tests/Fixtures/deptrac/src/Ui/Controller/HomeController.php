<?php

namespace App\Ui\Controller;

use App\Application\Service;
use App\Domain\Model;
use App\Infra\Db;

#[Db]
final class HomeController
{
    public function __invoke(Service $service): Model
    {
        $class = Db::class;

        return new Model();
    }
}
