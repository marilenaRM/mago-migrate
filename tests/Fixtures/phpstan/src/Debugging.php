<?php

declare(strict_types=1);

namespace Fixture;

trait DumpsState
{
    public function dump(): void
    {
        var_dump($this);
    }
}

final class Order
{
    use DumpsState;
}

final class Invoice
{
    use DumpsState;

    public function total(): int
    {
        var_dump('total');

        return 0;
    }
}

var_dump(1);
