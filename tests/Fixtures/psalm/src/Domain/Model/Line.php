<?php

declare(strict_types=1);

namespace Fixture\App\Domain\Model;

final class Line
{
    public function size(?string $name, string $kind): int
    {
        if ($kind == 'none') {
            return missing_function($kind);
        }

        return \strlen($name);
    }
}
