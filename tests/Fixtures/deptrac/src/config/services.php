<?php

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Infra\Db;

return static function (ContainerConfigurator $container): void {
    $container->services()->set(Db::class);
};
