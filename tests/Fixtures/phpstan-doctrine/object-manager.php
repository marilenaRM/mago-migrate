<?php

declare(strict_types=1);

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;

require_once __DIR__.'/vendor/autoload.php';

$configuration = new Configuration();
$configuration->setMetadataDriverImpl(new AttributeDriver([__DIR__.'/src']));
$configuration->setProxyDir(sys_get_temp_dir());
$configuration->setProxyNamespace('ShopProxies');

return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $configuration);
