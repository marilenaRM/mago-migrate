<?php

declare(strict_types=1);

namespace App\Application\Handler;

use App\Application\Command\PlaceOrder;
use App\Domain\Model\OrderRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;

final class PlaceOrderHandler
{
    public function __construct(private OrderRepository $orders, private LoggerInterface $logger, private ClockInterface $clock)
    {
    }

    public function __invoke(PlaceOrder $command): void
    {
        $this->logger->info((string) $this->orders->find($command->orderId)?->total()::class);
    }
}
