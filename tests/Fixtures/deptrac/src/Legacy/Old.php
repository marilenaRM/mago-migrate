<?php

namespace App\Legacy;

use App\Base;
use App\Infra\Db;

final class Old extends Base
{
    public function db(): Db
    {
        return new Db(new \App\Domain\Model());
    }
}
