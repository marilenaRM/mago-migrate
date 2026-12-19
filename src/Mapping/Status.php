<?php

declare(strict_types=1);

namespace MagoMigrate\Mapping;

enum Status: string
{
    /** Mago reports the same findings; the fixtures under tests/Fixtures prove it. */
    case Equivalent = 'equivalent';
    /** Mago checks the same thing, with known differences listed in the notes. */
    case Approximate = 'approximate';
    /** Mago has no check for it. */
    case Missing = 'missing';
}
