<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\CsFixer;

use MagoMigrate\CsFixer\RulesReader;
use PHPUnit\Framework\TestCase;

final class RulesReaderTest extends TestCase
{
    public function testLoadsAConfigurationOnceAndResolvesItsFinderWherePhpCsFixerRuns(): void
    {
        $workspace = \dirname(__DIR__).'/Fixtures/php-cs-fixer-relative';
        $reader = new RulesReader($workspace);

        // The configuration declares a function: a second `require` would be fatal.
        self::assertTrue($reader->read($workspace.'/.php-cs-fixer.dist.php')->has('braces_position'));
        self::assertSame([$workspace.'/src/Clock.php'], $reader->files($workspace.'/.php-cs-fixer.dist.php'));
    }
}
