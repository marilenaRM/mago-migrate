<?php

declare(strict_types=1);

namespace App\Domain\Service;

final class Discount
{
    public function of(\App\Application\Command\PlaceOrder $command): float
    {
        return 0.0;
    }
}
