<?php

declare(strict_types=1);

namespace App\Domain\Model;

interface OrderRepository
{
    public function find(int $id): ?Order;
}
