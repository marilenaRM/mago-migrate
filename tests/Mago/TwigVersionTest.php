<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Mago;

use MagoMigrate\Mago\TwigVersion;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TwigVersionTest extends TestCase
{
    #[TestWith(['project', '^2.12|^3.0', '3.21'])]
    #[TestWith(['library', '^2.12|^3.0', '3.0'])]
    #[TestWith([null, '^3.15 || ^4.0', '3.15'])]
    #[TestWith([null, '^4.0', '3.29'])]
    #[TestWith([null, '^3', '3.0'])]
    // Through another package, such as symfony/twig-bundle.
    #[TestWith([null, '*', '3.21'])]
    #[TestWith([null, null, '3.21'])]
    #[TestWith(['project', null, '3.21'])]
    public function testAnApplicationHasItsLockedVersionALibraryItsLowest(?string $type, ?string $constraint, ?string $expected): void
    {
        $directory = sys_get_temp_dir().'/mago-migrate-version-'.bin2hex(random_bytes(6));
        mkdir($directory);
        file_put_contents($directory.'/composer.json', json_encode(array_filter(['type' => $type, 'require' => array_filter(['twig/twig' => $constraint])]), \JSON_THROW_ON_ERROR));
        file_put_contents($directory.'/composer.lock', '{"packages": [{"name": "twig/twig", "version": "v3.21.1"}]}');

        try {
            self::assertSame($expected, TwigVersion::lowest($directory));
        } finally {
            unlink($directory.'/composer.json');
            unlink($directory.'/composer.lock');
            rmdir($directory);
        }
    }
}
