<?php

namespace App\Tests;

final class ModelFixture
{
    public function test(): \App\Infra\Db
    {
        return new \App\Infra\Db(new \App\Domain\Model());
    }
}
