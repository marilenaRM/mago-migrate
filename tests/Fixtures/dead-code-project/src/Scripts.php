<?php

declare(strict_types=1);

namespace Shop;

final class Scripts
{
    public static function install(): void
    {
    }

    public function onKernelRequest(): void
    {
    }
}

echo (new Shape())->name();
