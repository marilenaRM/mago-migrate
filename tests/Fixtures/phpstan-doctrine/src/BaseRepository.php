<?php

declare(strict_types=1);

namespace Shop;

use Doctrine\ORM\EntityRepository;

/**
 * @template T of object
 *
 * @extends EntityRepository<T>
 */
class BaseRepository extends EntityRepository
{
}
