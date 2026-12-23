<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\ORM\Mapping as ORM;

#[ORM\MappedSuperclass]
abstract class Party
{
    // Checked once, not again in Supplier.
    #[ORM\Column(type: 'string', nullable: true)]
    protected string $email = '';
}
