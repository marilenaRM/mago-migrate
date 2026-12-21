<?php

namespace App\Infra;

use Acme\Lib\Client;
use App\Application\Service;
use App\Domain\Model;

#[\Attribute]
final class Db
{
    /** @var Client|null skipped too: Deptrac's skip_violations hold for docblocks */
    private $cached;

    public function __construct(private Model $model, private ?Service $service = null)
    {
    }

    public function panel(): ?\App\UiInternal\Panel
    {
        return null;
    }

    public function client(): Client
    {
        return new Client();
    }
}
