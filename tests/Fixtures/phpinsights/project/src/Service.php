<?php

declare(strict_types=1);

namespace App;

class Service
{
    private string $name = 'service';

    public function setName(string $name): void
    {
        if (! $name) {
            return;
        }
        $this->name = $name;
    }

    public function setLocale(string $name): void
    {
        $this->name = "in {$name}" ;
    }

    public function level(int $value): int
    {
        if ($value > 3) {
            return 3;
        } elseif ($value > 2) {
            return 2;
        } elseif ($value > 1) {
            return 1;
        } else {
            return 0;
        }
    }

    public function run(string $code): void
    {
        global $debug;
        dump($debug);
        eval($code);
    }
}
