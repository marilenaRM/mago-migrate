<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Basket
{
    #[ORM\Id]
    #[ORM\Column]
    private string $code = '';

    // Doctrine sets a persistent collection, not an array.
    /** @var array<int, Order> */
    #[ORM\ManyToMany(targetEntity: Order::class)]
    private array $orders = [];

    /** @var Collection<int, Customer> */
    #[ORM\ManyToMany(targetEntity: Order::class)]
    private Collection $wrong;

    /** @param Collection<int, Customer> $wrong */
    final public function __construct(Collection $wrong)
    {
        $this->wrong = $wrong;
    }

    /** @return list<mixed> */
    public function all(): array
    {
        return [$this->code, $this->orders, $this->wrong];
    }
}
