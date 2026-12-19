<?php
declare(strict_types=1);

namespace Fixtures;
enum NPathEnum { case A; public function label(): string { return $this === self::A ? 'a' : 'b'; } }
abstract class NPathPaths { abstract public function run(): void;
    public function make() {
        $x = new class { public function inner($a) { if ($a) {} if ($a) {} return 1; } };
        if ($x) {}
        $f = fn ($a) => $a ? 1 : 2;
        return $x;
    }
    public function colon($a) {
        if ($a): echo 1; echo 2; elseif ($a > 1): echo 3; else: echo 4; endif;
        while ($a): $a--; endwhile;
        $b = $a and $a ? 1 : 2;
        $c = $a ?: $a ?: 3;
        return $a && $a && $a;
    }
}
interface NPathInterface { public function x(); }

function npath($a, $b): int
{
    $x = ($a && $b) ? 1 : 2;
    $y = $a && $b ? 1 : 2;
    foreach ([$a] as $item) {
        try {
            $x += $item;
        } catch (\Exception $e) {
            return 0;
        } finally {
            $y++;
        }
    }
    for ($i = 0; $i < 3 && $a; $i++) {
        do {
            $b--;
        } while ($b > 0 || $a);
    }
    switch ($a) {
        case 1 && 2:
            break;
        default:
            $f = function () use ($a) { if ($a) { return 1; } return 2; };
    }

    return $a ? $x : $y;
}

final class NPathConstants
{
    public function defaults($value = PHP_INT_SIZE ? 1 : 2): int
    {
        static $cache = PHP_INT_SIZE ? 1 : 2;
        $closure = function ($other = PHP_INT_SIZE ? 1 : 2) {
            return $other;
        };
        if ($value) {
            return $cache;
        }

        return $closure();
    }

    public function nested($value): int
    {
        function npathNested($other): void
        {
            if ($other) {
            }
            if ($other > 1) {
            }
        }

        return $value ? 1 : 2;
    }
}
