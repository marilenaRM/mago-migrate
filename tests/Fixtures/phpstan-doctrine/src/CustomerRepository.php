<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\ORM\EntityRepository;

/** @extends EntityRepository<Customer> */
class CustomerRepository extends EntityRepository
{
    public function best(): ?Customer
    {
        $this->findBy(['nickname' => 'x']);

        return $this->findOneByName('x');
    }
}
