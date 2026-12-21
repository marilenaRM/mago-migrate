<?php

namespace App\Domain;

use Acme\Lib\Client;
use App\Infra\Db;

final class Model
{
    /** @var Db|null */
    private $db;

    public function __construct(private Client $client)
    {
    }

    public function save(Db $db): void
    {
        if ($this->db instanceof Db) {
            return;
        }
    }
}
