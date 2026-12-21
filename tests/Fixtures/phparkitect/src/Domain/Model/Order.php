<?php

declare(strict_types=1);

namespace App\Domain\Model;

use App\Infra\Clock;
use App\Infra\Db;
use App\Infra\DbError;
use App\Infra\Mapping\Column;
use App\Infra\Shared\Money;
use App\Ui\Widget;

#[Column]
final class Order
{
    public const ?Db CONNECTION = null;

    /** @var OrderLine[] */
    private array $lines = [];

    /** @var Clock */
    private $clock;

    /** @Column */
    private $legacy;

    public function __construct(
        #[Column(
            name: 'id',
        )]
        private readonly Money $total,
    ) {
    }

    /**
     * @param Widget[] $widgets
     *
     * @return Db[]
     *
     * @throws DbError
     */
    public function save(Db $db, array $widgets): array
    {
        if ($db instanceof Db) {
            try {
                $db->write(Db::$tables);
            } catch (DbError $error) {
                return [];
            }
        }

        return array_map(static fn (OrderLine $line): Money => $line->price, $this->lines);
    }

    public function total(): Money
    {
        return $this->total;
    }
}
