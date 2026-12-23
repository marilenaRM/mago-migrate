<?php

declare(strict_types=1);

namespace Fixture\Sms\Tests;

final class SenderCase
{
    public function size(?string $name, string $kind): int
    {
        if ($kind == 'none') {
            return missing_function($kind);
        }

        return \strlen($name);
    }
}
