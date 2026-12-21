<?php

declare(strict_types=1);

namespace Fixture;

use ArrayObject;

final class Greeter
{
    public function __construct(
        private readonly string $greeting = 'Hello',
    ) {}

    public function greet(?string $name): string
    {
        $names = (new ArrayObject([$name ?? 'world']))->getArrayCopy();

        return ($this->greeting.', '.implode(' and ', $names).'!');
    }
}
