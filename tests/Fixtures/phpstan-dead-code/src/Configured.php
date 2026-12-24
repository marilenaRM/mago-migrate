<?php

declare(strict_types=1);

namespace Shop;

final class Configured
{
    public const string CURRENCY = 'EUR';
    public const string LOCALE = 'fr';

    public function __construct()
    {
    }

    public function setLogger(): void
    {
    }

    public function build(): Built
    {
        return new Built();
    }

    public function notCalled(): void
    {
    }
}

final class Built
{
}

final class Removed
{
    public function __construct()
    {
    }
}

enum Mode: string
{
    case Live = 'live';
    case Test = 'test';
}

enum Size: string
{
    case Small = 's';
    case Large = 'l';

    public static function of(string $size): self
    {
        return self::from($size);
    }
}

enum Fixed: string
{
    case Used = 'used';
    case Dead = 'dead';
}

echo Size::of('s')->value;
echo Fixed::from('used')->value;
