<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Phpstan\LevelMapping;
use MagoMigrate\Phpstan\Parameters;
use PHPUnit\Framework\TestCase;

final class ParametersTest extends TestCase
{
    public function testReadsTheConfigurationThroughPhpstan(): void
    {
        $root = \dirname(__DIR__, 2);
        $workspace = $root.'/tests/Fixtures/phpstan-levels';
        $parameters = Parameters::read($root.'/vendor/bin/phpstan', $workspace.'/phpstan.neon', $workspace);

        self::assertSame(LevelMapping::MAX, $parameters->level);
        self::assertSame([$workspace.'/src'], $parameters->paths);
        self::assertTrue($parameters->treatPhpDocTypesAsCertain);
        self::assertFalse($parameters->flags['checkUninitializedProperties']);
    }

    public function testNormalisesWhatDumpParametersPrints(): void
    {
        $parameters = Parameters::fromArray([
            'level' => '7',
            'excludePaths' => ['analyseAndScan' => ['/project/a'], 'analyse' => ['/project/b']],
            'treatPhpDocTypesAsCertain' => false,
            'checkUninitializedProperties' => true,
            'exceptions' => ['check' => ['missingCheckedExceptionInThrows' => true]],
        ]);

        self::assertSame(7, $parameters->level);
        self::assertSame(['/project/b', '/project/a'], $parameters->excludePaths);
        self::assertFalse($parameters->treatPhpDocTypesAsCertain);
        self::assertTrue($parameters->flags['checkUninitializedProperties']);
        self::assertTrue($parameters->flags['missingCheckedExceptionInThrows']);
        self::assertNull(Parameters::fromArray(['level' => null])->level);
    }
}
