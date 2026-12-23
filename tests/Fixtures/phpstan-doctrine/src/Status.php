<?php

declare(strict_types=1);

namespace Shop;

enum Status: string
{
    case Open = 'open';
    case Closed = 'closed';
}
