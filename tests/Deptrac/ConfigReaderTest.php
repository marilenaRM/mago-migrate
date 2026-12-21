<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Deptrac;

use MagoMigrate\Deptrac\ConfigReader;
use PHPUnit\Framework\TestCase;

final class ConfigReaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/mago-migrate-deptrac-'.bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory.'/*') ?: []);
        rmdir($this->directory);
    }

    public function testMergesImportsAndSubstitutesParameters(): void
    {
        $this->write('layers.yaml', <<<'YAML'
            deptrac:
              layers:
                - name: Domain
                  collectors:
                    - { type: classLike, value: '%namespace%\\Domain\\.*' }
              ruleset:
                Domain: ~
            YAML);
        $this->write('deptrac.yaml', <<<'YAML'
            imports:
              - layers.yaml
            parameters:
              namespace: ^App
            deptrac:
              paths: ['%projectDirectory%/src']
              layers:
                - name: Infra
                  collectors:
                    - { type: classLike, value: '%namespace%\\Infra\\.*' }
              ruleset:
                Infra: [Domain]
              analyser:
                types: [class, use]
            YAML);

        $config = (new ConfigReader())->read($this->directory.'/deptrac.yaml');

        self::assertSame(['Domain', 'Infra'], array_keys($config->layers));
        self::assertSame('^App\\\\Infra\\\\.*', $config->layers['Infra'][0]['value']);
        self::assertSame([realpath($this->directory).'/src'], $config->paths);
        self::assertSame(['Domain' => [], 'Infra' => ['Domain']], $config->ruleset);
        self::assertSame(['class', 'use'], $config->types);
    }

    public function testReadsAnOldDepfile(): void
    {
        $this->write('depfile.yaml', <<<'YAML'
            parameters:
              paths: [src]
              exclude_files: ['#Test#']
              layers:
                - name: Domain
                  collectors:
                    - { type: className, value: ^App\\Domain\\.* }
              ruleset:
                Domain: ~
            YAML);

        $config = (new ConfigReader())->read($this->directory.'/depfile.yaml');

        self::assertSame(['src'], $config->paths);
        self::assertSame(['#Test#'], $config->excludePatterns);
        self::assertSame(['Domain'], array_keys($config->layers));
        self::assertSame(ConfigReader::DEFAULT_TYPES, $config->types);
    }

    public function testInheritsAllowedLayersThroughAPlus(): void
    {
        $this->write('deptrac.yaml', <<<'YAML'
            deptrac:
              ruleset:
                Ui: [+Application]
                Application: [+Domain, Vendor]
                Domain: [Vendor]
            YAML);

        $config = (new ConfigReader())->read($this->directory.'/deptrac.yaml');

        self::assertSame(['Vendor', 'Domain', 'Application'], $config->allowedLayers('Ui'));
    }

    public function testRejectsACircularInheritance(): void
    {
        $this->write('deptrac.yaml', "deptrac:\n  ruleset:\n    A: [+B]\n    B: [+A]\n");

        $this->expectExceptionMessage('The Deptrac ruleset inherits circularly: A -> B -> A.');

        (new ConfigReader())->read($this->directory.'/deptrac.yaml')->allowedLayers('A');
    }

    public function testRejectsAPhpConfiguration(): void
    {
        $this->write('deptrac.php', "<?php\n");

        $this->expectExceptionMessage('only deptrac.yaml files are read');

        (new ConfigReader())->read($this->directory.'/deptrac.php');
    }

    private function write(string $name, string $contents): void
    {
        file_put_contents($this->directory.'/'.$name, $contents);
    }
}
