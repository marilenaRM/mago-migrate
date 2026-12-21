<?php

declare(strict_types=1);

namespace App\Infra\Shared;

final readonly class Money
{
    public function __construct(public int $cents)
    {
    }
}
