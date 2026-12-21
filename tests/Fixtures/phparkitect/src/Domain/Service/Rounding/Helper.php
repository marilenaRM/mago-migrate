<?php

declare(strict_types=1);

namespace App\Domain\Service\Rounding;

final class Helper
{
    public function round(Discount $discount): \App\Domain\Service\Pricing
    {
        throw new \LogicException();
    }
}
