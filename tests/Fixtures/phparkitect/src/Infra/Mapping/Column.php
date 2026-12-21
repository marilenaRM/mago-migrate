<?php

declare(strict_types=1);

namespace App\Infra\Mapping;

#[\Attribute]
final class Column
{
    public function __construct(public string $name = '')
    {
    }
}
