<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Order
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    // The column is nullable, not the property.
    #[ORM\Column(type: 'string', nullable: true)]
    private string $reference = '';

    // The property is nullable, not the column.
    #[ORM\Column(type: 'string')]
    private ?string $comment = null;

    // Both ways.
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTime $date;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private string $total = '0';

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    private int $discount = 0;

    #[ORM\Column(type: 'boolean')]
    private bool $paid = false;

    #[ORM\Column(type: 'smallint')]
    private int $lines = 0;

    #[ORM\Column(type: 'float')]
    private float $weight = 0.0;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    private array $data = [];

    #[ORM\Column(type: 'json')]
    private Status $json;

    /** @var list<string> */
    #[ORM\Column(type: 'simple_array')]
    private array $tags = [];

    /** @var array<int> */
    #[ORM\Column(type: 'simple_array')]
    private array $sizes = [];

    #[ORM\Column(enumType: Status::class)]
    private Status $status = Status::Open;

    // An integer column for a string enum.
    #[ORM\Column(type: 'integer', enumType: Status::class)]
    private Status $level = Status::Open;

    /** @var list<Status> */
    #[ORM\Column(type: 'simple_array', enumType: Status::class)]
    private array $history = [];

    #[ORM\ManyToOne(inversedBy: 'orders')]
    #[ORM\JoinColumn(nullable: false)]
    private Customer $customer;

    // The join column is nullable, not the property.
    #[ORM\ManyToOne]
    private Customer $payer;

    // The property is nullable, not the join column.
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Customer $recipient = null;

    // Another class.
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    private ?Order $previous = null;

    /** @return list<mixed> */
    public function all(): array
    {
        return [$this->id, $this->reference, $this->comment, $this->date, $this->total, $this->discount, $this->paid, $this->lines, $this->weight, $this->data, $this->json, $this->tags, $this->sizes, $this->status, $this->level, $this->history, $this->customer, $this->payer, $this->recipient, $this->previous];
    }
}
