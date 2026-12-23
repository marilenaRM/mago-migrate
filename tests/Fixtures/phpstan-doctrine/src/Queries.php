<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

final class Queries
{
    public function __construct(private EntityManagerInterface $manager, private ManagerRegistry $registry)
    {
    }

    public function criteria(): void
    {
        $orders = $this->manager->getRepository(Order::class);
        $orders->findBy(['total' => '1', 'customer' => 2]);
        $orders->findBy(['nope' => 1]);
        $orders->findOneBy(['nope' => 1]);
        $orders->count(['nope' => 1]);
        $orders->findBy([], ['nope' => 'ASC']);
        $this->manager->getRepository(Customer::class)->count(['nope' => 1]);
    }

    public function types(): ?string
    {
        $this->registry->getRepository(Customer::class)->best()?->getName();
        $this->manager->getRepository(Customer::class)->worst();
        $this->manager->getRepository(Order::class)->findByTotal('1')[0]->nope();
        $this->manager->getRepository(Order::class)->findByNope('1');
        $this->manager->getRepository(Order::class)->countByTotal('1')->nope();

        return $this->manager->getRepository(Customer::class)->best()?->getName();
    }

    public function dql(): void
    {
        $this->manager->createQuery('SELECT o FROM Shop\Order o WHERE o.total = 1');
        $this->manager->createQuery('SELECT o FROM Shop\Order o WHERE o.nope = 1');
        $this->manager->createQuery('SELECT o FROM Shop\Order');
        $this->manager->createQueryBuilder()->select('o')->from(Order::class, 'o')->where('o.nope = 1')->getQuery();
    }
}
