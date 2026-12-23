<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Psalm;

use MagoMigrate\Psalm\Config;
use MagoMigrate\Psalm\ConfigReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigReaderTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir().'/mago-migrate-psalm-reader-'.bin2hex(random_bytes(4));
        foreach (['src/A/Tests', 'src/A/B/Tests', 'src/C'] as $path) {
            mkdir($directory.'/'.$path, recursive: true);
        }
        $this->directory = (string) realpath($directory);
        touch($this->directory.'/src/one.php');
        touch($this->directory.'/src/C/two.php');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->directory));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function wildcards(): iterable
    {
        yield 'one directory' => ['<directory name="src/*/Tests"/>', ['src/A/Tests']];
        yield 'any depth' => ['<directory name="src/**/Tests"/>', ['src/A/B/Tests', 'src/A/Tests']];
        yield 'a meaningless end' => ['<directory name="src/A/**"/>', ['src/A']];
        yield 'files' => ['<file name="src/*.php"/>', ['src/one.php']];
        yield 'files at any depth' => ['<file name="src/**/*.php"/>', ['src/C/two.php', 'src/one.php']];
        yield 'part of a name' => ['<directory name="s*/C"/>', ['src/C']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('wildcards')]
    public function testWildcards(string $element, array $expected): void
    {
        $config = $this->read('<psalm><projectFiles>'.$element.'</projectFiles></psalm>');

        self::assertSame(array_map(fn (string $path): string => $this->directory.'/'.$path, $expected), $config->projectPaths);
    }

    public function testIncludedHandlersAndRepeatedOnesAreMerged(): void
    {
        file_put_contents($this->directory.'/handlers.xml', '<issueHandlers xmlns="https://getpsalm.org/schema/config"><UndefinedClass errorLevel="info"/></issueHandlers>');
        $config = $this->read('<psalm xmlns="https://getpsalm.org/schema/config" xmlns:xi="http://www.w3.org/2001/XInclude"><projectFiles><directory name="src"/></projectFiles><xi:include href="handlers.xml"/><issueHandlers><UndefinedClass><errorLevel type="error"><directory name="src/C"/></errorLevel></UndefinedClass></issueHandlers></psalm>');

        self::assertSame('info', $config->handlers['UndefinedClass']->levelIn($this->directory.'/src/one.php'));
        self::assertSame('error', $config->handlers['UndefinedClass']->levelIn($this->directory.'/src/C/two.php'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalid(): iterable
    {
        yield 'not XML' => ['<psalm', 'is not valid XML'];
        yield 'another tool' => ['<ruleset/>', 'is not a Psalm configuration'];
        yield 'a level Psalm lacks' => ['<psalm errorLevel="9"/>', 'Invalid errorLevel "9"'];
        yield 'an unknown handler level' => ['<psalm><issueHandlers><UndefinedClass errorLevel="warning"/></issueHandlers></psalm>', 'Unexpected error level "warning" for UndefinedClass'];
    }

    #[DataProvider('invalid')]
    public function testInvalidConfigurations(string $xml, string $message): void
    {
        $this->expectExceptionMessage($message);
        $this->read($xml);
    }

    private function read(string $xml): Config
    {
        file_put_contents($this->directory.'/psalm.xml', $xml);

        return (new ConfigReader())->read($this->directory.'/psalm.xml');
    }
}
