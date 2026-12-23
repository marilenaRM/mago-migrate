<?php

declare(strict_types=1);

namespace Shop;

/**
 * @extends BaseRepository<Supplier>
 */
class SupplierRepository extends BaseRepository
{
    public function check(): void
    {
        $this->findBy(['roles' => 1]);
        $this->count(['nope' => 1]);
        $this->findOneByNope(1);
    }
}
