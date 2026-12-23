<?php

declare(strict_types=1);

// The fixture's autoloader, as Composer would generate it for a project.
require_once __DIR__.'/../../../../vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $file = __DIR__.'/../src/'.str_replace('\\', '/', substr($class, \strlen('Shop\\'))).'.php';
    if (str_starts_with($class, 'Shop\\') && is_file($file)) {
        require $file;
    }
});
