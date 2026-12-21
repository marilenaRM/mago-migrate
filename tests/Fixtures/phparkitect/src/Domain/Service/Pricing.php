<?php

declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Model\Order;
use App\Infra\Db;
use Psr\Log\LoggerInterface;

final class Pricing
{
    public function __construct(private LoggerInterface $logger, private Discount $discount, private Db $db)
    {
    }

    public function price(Order $order, \DateTimeImmutable $at): Order
    {
        $this->logger->info('priced', ['at' => $at, 'helper' => Rounding\Helper::class]);

        return $order;
    }
}
