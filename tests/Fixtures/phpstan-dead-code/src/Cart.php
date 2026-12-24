<?php

declare(strict_types=1);

namespace Shop;

interface Priced
{
    public function price(): int;

    public function neverAsked(): int;
}

abstract class Item implements Priced
{
    public const int USED = 1;
    public const int DEAD = 2;
    protected const int RATE = 10;

    public function price(): int
    {
        return $this->base() * static::RATE;
    }

    public function neverAsked(): int
    {
        return 0;
    }

    abstract protected function base(): int;

    public function overridden(): string
    {
        return 'item';
    }
}

final class Book extends Item
{
    protected const int RATE = 5;

    protected function base(): int
    {
        return self::USED;
    }

    public function overridden(): string
    {
        return 'book, then '.parent::overridden();
    }
}

trait Counted
{
    private int $count = 0;

    public function increment(): void
    {
        ++$this->count;
    }

    public function count(): int
    {
        return $this->count;
    }

    abstract public function inTrait(): void;
}

final class Cart implements \Countable
{
    use Counted;

    public int $unused;

    /** @var list<Item> */
    private array $appended = [];

    private ?string $neverWritten;

    public ?string $label = null;

    public function __construct(private readonly Item $item, private readonly int $neverRead)
    {
    }

    public function total(): int
    {
        $this->appended[] = $this->item;

        return $this->item->price() + \strlen($this->neverWritten ?? '');
    }

    public function inTrait(): void
    {
    }

    public function first(): void
    {
        $this->second();
    }

    private function second(): void
    {
    }

    public function ping(): void
    {
        $this->pong();
    }

    public function pong(): void
    {
        $this->ping();
    }

    public function callable(): void
    {
    }

    public function named(): void
    {
    }

    public function string(): void
    {
    }

    public static function create(): self
    {
        return new self(new Book(), 1);
    }

    /** @api */
    public function published(): void
    {
    }

    public function __toString(): string
    {
        return $this->fromMagic();
    }

    public function fromMagic(): string
    {
        return '';
    }

    public function onMixed(): void
    {
    }

    public function impossible(): void
    {
    }

    public function onlyTested(): void
    {
    }
}

final class Handlers
{
    public function one(): void
    {
    }

    public function two(): void
    {
    }

    public function run(string $name): void
    {
        $this->$name();
    }
}

final class NeverBuilt
{
    public function __construct()
    {
    }
}

final class Reflected
{
    public int $seen = 1;

    public function found(): void
    {
    }

    public function missed(): void
    {
    }
}

function checkout(mixed $anything, \stdClass $data): void
{
    $cart = Cart::create();
    $cart->total();
    $cart->increment();
    array_map([$cart, 'callable'], []);
    $cart->named(...);
    array_map('Shop\Cart::create', []);
    $anything->onMixed();
    echo $anything->label;
    if (!$cart instanceof Cart) {
        $cart->impossible();
    }
    (new Handlers())->run('one');
    (new \ReflectionClass(Reflected::class))->getMethod('found');
    (new \ReflectionClass(Reflected::class))->getProperty('seen');
    (new Book())->overridden();
}
