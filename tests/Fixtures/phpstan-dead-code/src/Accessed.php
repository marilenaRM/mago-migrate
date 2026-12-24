<?php

declare(strict_types=1);

namespace Shop;

/** Accesses through types and names only known at run time. */
class Registry
{
    public const int FIRST = 1;
    public const int SECOND = 2;

    public string $byName = '';

    public function byConstantName(string $name): mixed
    {
        return \constant(self::class.'::'.$name);
    }

    public function dynamicConstant(string $name): mixed
    {
        return static::{$name};
    }

    public function number(): int
    {
        return 1;
    }

    public function property(string $name): mixed
    {
        return $this->$name;
    }
}

class Registered extends Registry
{
    public function __construct()
    {
    }
}

final class Lonely
{
    public function __construct()
    {
        $this->started();
    }

    private function started(): void
    {
    }

    public static function build(): static
    {
        return new static();
    }
}

final class Unlikely
{
    public const string ONE = '1';
    public const string TWO = '2';
}

final class Impossible
{
    public const string ONLY_THERE = '3';
}

final class Command
{
    public function execute(): void
    {
        Lonely::build();
    }
}

abstract class Step
{
    public function run(): void
    {
        $this->before();
        static::label();
        $this->after();
    }

    protected function before(): void
    {
    }

    abstract protected function after(): void;

    protected static function label(): string
    {
        return '';
    }

    protected function skipped(): void
    {
    }
}

final class Pay extends Step
{
    protected function before(): void
    {
        parent::before();
    }

    protected function after(): void
    {
    }

    protected static function label(): string
    {
        return 'pay';
    }

    protected function skipped(): void
    {
        parent::skipped();
    }
}

function access(string $class, object $object): void
{
    $registry = new Registry();
    $registry->dynamicConstant('FIRST');
    $registry->property('byName');
    $object->execute();
    new $class();
    $number = $registry->number();
    if (\is_int($number)) {
        echo $number;
    } else {
        echo Impossible::ONLY_THERE;
    }
    $any = 'x' === $class ? 'ONE' : 'TWO';
    echo Unlikely::{$any};
    (new Pay())->run();
}
