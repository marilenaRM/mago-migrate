<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SupplierRepository::class)]
class Supplier extends Party
{
    use Timestamps;

    #[ORM\Id]
    #[ORM\ManyToOne]
    private Customer $customer;

    #[ORM\Column(type: 'simple_array')]
    private array $roles = [];

    #[ORM\Column(type: 'json')]
    private array $raw = [];

    #[ORM\Column(type: 'json')]
    private int|bool|null $anything = null;

    #[ORM\Column(type: 'bigint')]
    private int $big = 0;

    #[ORM\Column(type: 'integer')]
    private float $ratio = 0.0;

    #[ORM\Column(type: 'text')]
    private mixed $mixed = null;

    #[ORM\Column(type: 'string')]
    private $untyped;

    #[ORM\ManyToMany(targetEntity: Order::class)]
    private Collection $raws;

    /** @var Collection|Order[] */
    #[ORM\ManyToMany(targetEntity: Order::class)]
    private $old;

    /** @var iterable<Order> */
    #[ORM\ManyToMany(targetEntity: Order::class)]
    private iterable $iterable = [];

    /** @var Collection<int, Order>|null */
    #[ORM\ManyToMany(targetEntity: Order::class)]
    private ?Collection $optional = null;

    /** @var ArrayCollection<int, Order> */
    #[ORM\ManyToMany(targetEntity: Order::class)]
    private ArrayCollection $precise;

    public function __construct(
        Customer $customer,
        #[ORM\Column(type: 'string', nullable: true)]
        private string $promoted,
    ) {
        $this->customer = $customer;
        $this->untyped = 'x';
        $this->raws = new ArrayCollection();
        $this->old = new ArrayCollection();
        $this->precise = new ArrayCollection();
    }

    /** @return list<mixed> */
    public function all(): array
    {
        return [$this->customer, $this->roles, $this->raw, $this->anything, $this->big, $this->ratio, $this->mixed, $this->untyped, $this->raws, $this->old, $this->iterable, $this->optional, $this->precise, $this->promoted];
    }
}
