<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Arkitect;

use MagoMigrate\Arkitect\ConfigLoader;
use PHPUnit\Framework\TestCase;

final class ConfigLoaderTest extends TestCase
{
    public function testReadsTheClassSetsAsPhpArkitectBuildsThem(): void
    {
        $fixtures = (string) realpath(__DIR__.'/../Fixtures/phparkitect');
        $config = (new ConfigLoader())->load($fixtures.'/phparkitect.php');

        self::assertSame($fixtures, $config->directory());
        self::assertCount(1, $config->sets);
        self::assertSame([$fixtures.'/src'], $config->sets[0]->directories);
        self::assertContains($fixtures.'/src/Domain/Model/Order.php', $config->files());
        self::assertNotContains($fixtures.'/src/Generated/Proxy.php', $config->files());
        self::assertCount(10, $config->rules());
        self::assertSame('Rule #8: classes that reside in one of these namespaces: App\Application\Command except App\Application\Command\Legacy* should be readonly', $config->rules()[7]->label());
    }

    public function testAGlobDirectoryStandsForEveryDirectoryItMatches(): void
    {
        $fixtures = (string) realpath(__DIR__.'/../Fixtures/phparkitect');
        $file = (string) tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $source = var_export($fixtures.'/src/{Domain,Ui}/*', true);
        file_put_contents($file, <<<PHP
            <?php
            use Arkitect\ClassSet;
            use Arkitect\CLI\Config;
            use Arkitect\Expression\ForClasses\HaveNameMatching;
            use Arkitect\Expression\ForClasses\IsFinal;
            use Arkitect\Rules\Rule;

            return static function (Config \$config): void {
                \$config->add(ClassSet::fromDir({$source}), Rule::allClasses()->that(new HaveNameMatching('*'))->should(new IsFinal())->because('a'));
            };
            PHP);
        try {
            $set = (new ConfigLoader())->load($file)->sets[0];
        } finally {
            unlink($file);
        }

        $directories = $set->directories;
        sort($directories);
        self::assertSame([
            $fixtures.'/src/Domain/Model',
            $fixtures.'/src/Domain/Service',
            $fixtures.'/src/Ui/Controller',
        ], $directories);
        self::assertNotContains($fixtures.'/src/Ui/Widget.php', $set->files);
    }
}
