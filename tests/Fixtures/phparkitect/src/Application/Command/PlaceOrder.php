<?php

declare(strict_types=1);

namespace App\Application\Command;

final readonly class PlaceOrder
{
    public function __construct(public int $orderId)
    {
    }
}
