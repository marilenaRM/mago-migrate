<?php

declare(strict_types=1);

namespace App\Infra\Repository;

use App\Domain\Model\Order;
use App\Domain\Model\OrderRepository;

final class DoctrineOrderRepository implements OrderRepository
{
    public function find(int $id): ?Order
    {
        return null;
    }
}
