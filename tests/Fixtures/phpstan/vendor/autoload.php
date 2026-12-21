<?php

declare(strict_types=1);

// Stands in for the fixture project's Composer autoloader: PHPStan's CLI and the bridge's worker
// load it from the project root, before they build the rules.
spl_autoload_register(static function (string $class): void {
    if ('MagoMigrate\Tests\Fixtures\Phpstan\NoVarDumpRule' === $class) {
        require __DIR__.'/../rules/NoVarDumpRule.php';
    }
});
