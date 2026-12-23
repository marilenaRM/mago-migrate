<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Embeddable]
final class Address
{
    #[ORM\Column]
    public string $city = '';

    final public function __construct()
    {
    }
}
