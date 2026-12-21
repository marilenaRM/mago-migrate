<?php

declare(strict_types=1);

namespace App\Application\Command;

final class CancelOrder
{
    public function __construct(public int $orderId)
    {
    }
}
