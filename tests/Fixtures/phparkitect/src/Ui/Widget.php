<?php

declare(strict_types=1);

namespace App\Ui;

use App\Infra\Db;
use App\Infra\Shared\Money;

final class Widget
{
    public function render(Money $money, Db $db): string
    {
        return (string) $money->cents;
    }
}
