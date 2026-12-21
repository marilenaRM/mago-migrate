<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Infra\Shared\Money;

class OrderLine
{
    public function __construct(public Money $price)
    {
    }
}
