<?php

declare(strict_types=1);

namespace Fixtures;

final class Design
{
    public function debug(mixed $value): void
    {
        var_dump($value);
        print_r($value);
        printf('%s', 'kept');
    }

    public function evaluate(string $code): mixed
    {
        return eval($code);
    }

    public function jump(): void
    {
        goto end;
        end:
    }

    public function swallow(): void
    {
        try {
            $this->debug(1);
        } catch (\RuntimeException $exception) {
        }

        try {
            $this->debug(2);
        } catch (\LogicException $exception) {
            throw $exception;
        }
    }
}
