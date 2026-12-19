<?php

declare(strict_types=1);

namespace Fixtures;

final class ExtensionRules extends \DateTime
{
    private int $id = 0;

    public static function make(): self
    {
        return new self();
    }

    public function statics(): mixed
    {
        $first = Helper::build();
        $second = self::make();
        $third = static::make();
        $fourth = parent::format('Y');
        $callable = Helper::build(...);

        return [$first, $second, $third, $fourth, $callable, Helper::$shared, Helper::NAME, $this->id];
    }

    public function names(int $ab): void
    {
        $x = 1;
        $x = 2;
        for ($i = 0; $i < $x; ++$i) {
        }
        foreach ([1] as $k => $vv) {
        }
        try {
        } catch (\Exception $e) {
        }
        $cb = static fn (int $q): int => $q + $ab;
        [$m, $n] = [$cb, 2];
    }

    public function stops(): never
    {
        exit(1);
    }
}

function halt(): never
{
    die('stop');
}

final class ExtensionChains
{
    public function chains(object $obj): array
    {
        try {
            $value = 1;
        } catch (\Exception $ex) {
            $value = $ex->getCode();
        }

        for ($i = 0; $i < 2; ++$i) {
            $value += $i;
        }

        $obj->call(static fn (int $v): int => $v);

        return [Helper::build()->run(), Helper::build()['key'], (Helper::build())->run(), $value];
    }

    public function anonymous(): object
    {
        return new class {
            private int $id = 0;

            public function id(): int
            {
                return $this->id;
            }
        };
    }
}
