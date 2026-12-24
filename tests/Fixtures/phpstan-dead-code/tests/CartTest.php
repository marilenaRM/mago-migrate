<?php

declare(strict_types=1);

namespace Shop;

use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CartTest extends TestCase
{
    #[Before]
    public function prepare(): void
    {
    }

    protected function setUp(): void
    {
    }

    #[DataProvider('carts')]
    public function testOnlyTested(Cart $cart): void
    {
        $cart->onlyTested();
    }

    public static function carts(): iterable
    {
        yield [Cart::create()];
    }

    /** @dataProvider annotated */
    public function testAnnotated(): void
    {
        $this->helper();
    }

    public static function annotated(): iterable
    {
        yield [];
    }

    private function helper(): void
    {
    }

    public function unusedHelper(): void
    {
    }
}
