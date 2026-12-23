<?php

declare(strict_types=1);

namespace Fixture;

use Symfony\Component\DependencyInjection\ContainerInterface;

final class Services
{
    public function symfony(ContainerInterface $container): void
    {
        $container->get('app.public');
        $container->get('app.private');
        $container->get('app.unknown');
        if ($container->has('app.guarded')) {
            $container->get('app.guarded');
        }
        $container->get('app.optional', ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }

    public function psr(\Psr\Container\ContainerInterface $container): void
    {
        $container->get('app.private');
        $container->get('app.unknown');
    }
}
