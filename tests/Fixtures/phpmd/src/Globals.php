<?php

declare(strict_types=1);

namespace Fixtures;

final class Globals
{
    public function request(): mixed
    {
        return $_REQUEST['id'];
    }

    public function all(): mixed
    {
        return $GLOBALS['config'];
    }
}
