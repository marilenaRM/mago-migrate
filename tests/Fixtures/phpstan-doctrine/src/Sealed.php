<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class Sealed
{
    // Written by Doctrine, read by nothing.
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private int $id;

    #[ORM\Column]
    private string $label;

    private string $unmapped;

    public function __construct()
    {
        $this->label = 'x';
    }
}
