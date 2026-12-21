<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Deptrac;

use MagoMigrate\Deptrac\DeptracMigrator;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use PHPUnit\Framework\TestCase;

final class DeptracMigratorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = (string) realpath(sys_get_temp_dir()).'/mago-migrate-deptrac-'.bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            \assert($file instanceof \SplFileInfo);
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->directory);
    }

    public function testDeniesWhenAClassCannotBeSelectedAsADepender(): void
    {
        // App\Shared holds a Domain class and a class of no layer: an allowlist would deny the latter everything.
        $this->class('App\\Shared\\Entity');
        $this->class('App\\Shared\\Clock');
        $this->class('App\\Infra\\Db');
        $this->class('App\\Ui\\Page');
        $this->class('App\\Cli\\Command');
        $migration = $this->migrate(<<<'YAML'
            layers:
              - { name: Domain, collectors: [{ type: classLike, value: '^App\\Shared\\Entity$' }] }
              - { name: Infra, collectors: [{ type: classLike, value: '^App\\Infra\\.*' }] }
              - { name: Ui, collectors: [{ type: classLike, value: '^App\\Ui\\.*' }] }
              - { name: Cli, collectors: [{ type: classLike, value: '^App\\Cli\\.*' }] }
            ruleset:
              Domain: ~
              Ui: ~
              Cli: ~
              Infra: ~
            YAML);

        foreach ($migration->guardRestrictions() as $restriction) {
            self::assertArrayHasKey('deny-from', $restriction);
        }
    }

    public function testDeniesWhenClassesOfNoLayerSitInTheGlobalNamespace(): void
    {
        $this->class('App\\Domain\\Model');
        $this->class('App\\Ui\\Page');
        $this->class('App\\Cli\\Command');
        file_put_contents($this->directory.'/src/Kernel.php', "<?php\n\nfinal class Kernel\n{\n}\n");
        $migration = $this->migrate(<<<'YAML'
            layers:
              - { name: Domain, collectors: [{ type: classLike, value: '^App\\Domain\\.*' }] }
              - { name: Ui, collectors: [{ type: classLike, value: '^App\\Ui\\.*' }] }
              - { name: Cli, collectors: [{ type: classLike, value: '^App\\Cli\\.*' }] }
            ruleset:
              Domain: ~
              Ui: ~
              Cli: ~
            YAML);

        self::assertNotSame([], $migration->guardRestrictions());
        foreach ($migration->guardRestrictions() as $restriction) {
            self::assertArrayHasKey('deny-from', $restriction);
        }
    }

    public function testDeniesWhenTwoLayersShareANamespace(): void
    {
        $this->class('App\\Shared\\Entity');
        $this->class('App\\Shared\\Repository');
        $this->class('App\\Ui\\Page');
        $this->class('App\\Cli\\Command');
        $migration = $this->migrate(<<<'YAML'
            layers:
              - { name: Domain, collectors: [{ type: classLike, value: 'Entity$' }] }
              - { name: Infra, collectors: [{ type: classLike, value: 'Repository$' }] }
              - { name: Ui, collectors: [{ type: classLike, value: '^App\\Ui\\.*' }] }
              - { name: Cli, collectors: [{ type: classLike, value: '^App\\Cli\\.*' }] }
            ruleset:
              Domain: ~
              Ui: ~
              Cli: ~
              Infra: ~
            YAML);

        self::assertNotSame([], $migration->guardRestrictions());
        foreach ($migration->guardRestrictions() as $restriction) {
            self::assertArrayHasKey('deny-from', $restriction);
        }
    }

    public function testChecksThePrivateClassesOfALayerAsDependers(): void
    {
        $this->class('App\\Ui\\Page');
        $this->class('App\\UiInternal\\Widget');
        $this->class('App\\Infra\\Db');
        $migration = $this->migrate(<<<'YAML'
            layers:
              - name: Ui
                collectors:
                  - { type: classLike, value: '^App\\Ui\\.*' }
                  - { type: classLike, value: '^App\\UiInternal\\(?!Generated).*', private: true }
              - { name: Infra, collectors: [{ type: classLike, value: '^App\\Infra\\.*' }] }
            ruleset:
              Ui: ~
              Infra: ~
            YAML);

        $restriction = self::translation($migration, 'Layer Infra')->guardRestrictions[0];
        // Ui and its private classes may not use Infra: only Infra itself may.
        self::assertSame(['App\\Infra\\'], $restriction['allow-from'] ?? null);
        $ui = self::translation($migration, 'Layer Ui')->guardRestrictions;
        self::assertSame(['App\\Ui\\**', 'App\\UiInternal\\**'], array_column($ui, 'dependency'));
        self::assertSame(['App\\Infra\\'], $ui[1]['deny-from'] ?? null);
        self::assertContains('Guard reads a private collector as a public one; the plugin reports the other layers\' uses of its classes, under `mago analyze`.', self::translation($migration, 'Layer Ui')->notes);
    }

    public function testSaysThePluginChecksALayerDeniedOnlyToInheritance(): void
    {
        $this->class('App\\Base');
        $this->class('App\\Infra\\Db');
        $migration = $this->migrate(<<<'YAML'
            layers:
              - { name: Infra, collectors: [{ type: classLike, value: '^App\\Infra\\.*' }] }
              - { name: Legacy, collectors: [{ type: extends, value: 'App\\Base' }] }
            ruleset:
              Infra: ~
              Legacy: ~
            YAML);

        // Guard has nothing to deny Infra to, but the plugin checks Legacy's uses of it.
        self::assertSame(['Layer Legacy is selected by its inheritance: the plugin checks its uses of this layer, under `mago analyze`.'], self::translation($migration, 'Layer Infra')->notes);
    }

    public function testReportsALayerNoClassTakesAsMissing(): void
    {
        $this->class('App\\Domain\\Model');
        $migration = $this->migrate(<<<'YAML'
            layers:
              - { name: Domain, collectors: [{ type: classLike, value: '^App\\Domain\\.*' }] }
              - { name: Infra, collectors: [{ type: directory, value: 'src/Infra/.*' }] }
            ruleset:
              Domain: ~
              Infra: ~
            YAML);

        self::assertSame(Status::Missing, self::translation($migration, 'Layer Infra')->status);
        self::assertSame([], self::translation($migration, 'Layer Infra')->guardRestrictions);
    }

    public function testWritesPathsAndExcludesRelativeToTheConfiguration(): void
    {
        $this->class('App\\Domain\\Model');
        $this->class('App\\Domain\\Tests\\ModelCase');
        mkdir($this->directory.'/config');
        file_put_contents($this->directory.'/config/deptrac.yaml', <<<'YAML'
            deptrac:
              paths: ['%projectDirectory%/../src']
              exclude_files: ['#/Tests/#']
              layers:
                - { name: Domain, collectors: [{ type: classLike, value: '^App\\Domain\\.*' }] }
              ruleset:
                Domain: ~
            YAML);

        $migration = (new DeptracMigrator())->migrate($this->directory.'/config/deptrac.yaml');

        self::assertSame(['../src'], $migration->paths);
        // Mago ignores a glob climbing out of its workspace: the file is named instead.
        self::assertSame(['../src/Domain/Tests/ModelCase.php'], $migration->excludes);
    }

    private function migrate(string $deptrac): Migration
    {
        file_put_contents($this->directory.'/deptrac.yaml', "deptrac:\n  paths: [src]\n".preg_replace('/^/m', '  ', $deptrac));

        return (new DeptracMigrator())->migrate($this->directory.'/deptrac.yaml');
    }

    private function class(string $name): void
    {
        $parts = explode('\\', $name);
        $class = array_pop($parts);
        $directory = $this->directory.'/src/'.implode('/', \array_slice($parts, 1));
        if (!is_dir($directory)) {
            mkdir($directory, recursive: true);
        }
        file_put_contents($directory.'/'.$class.'.php', \sprintf("<?php\n\nnamespace %s;\n\nfinal class %s\n{\n}\n", implode('\\', $parts), $class));
    }

    private static function translation(Migration $migration, string $rule): Translation
    {
        foreach ($migration->translations as $translation) {
            if ($rule === $translation->sourceRule) {
                return $translation;
            }
        }

        self::fail('No translation for '.$rule);
    }
}
