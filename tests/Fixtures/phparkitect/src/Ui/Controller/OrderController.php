<?php

declare(strict_types=1);

namespace App\Ui\Controller;

use App\Ui\AbstractController;
use App\Ui\Route;

#[Route('/orders')]
final class OrderController extends AbstractController
{
    public function list(): \App\Infra\Db
    {
        return new \App\Infra\Db();
    }
}
