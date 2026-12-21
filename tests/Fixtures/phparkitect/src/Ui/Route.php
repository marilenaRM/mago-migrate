<?php

declare(strict_types=1);

namespace App\Ui;

#[\Attribute]
final class Route
{
    public function __construct(public string $path)
    {
    }
}
