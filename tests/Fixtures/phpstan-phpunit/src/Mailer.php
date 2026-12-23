<?php

declare(strict_types=1);

namespace Fixture;

interface Mailer
{
    public function send(string $to): bool;
}
