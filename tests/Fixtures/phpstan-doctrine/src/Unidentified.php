<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\ORM\Mapping as ORM;

// An entity without an identifier.
#[ORM\Entity]
class Unidentified
{
    #[ORM\Column]
    public string $name = '';
}
