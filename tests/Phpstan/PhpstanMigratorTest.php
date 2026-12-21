<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Phpstan\BridgeListing;
use MagoMigrate\Phpstan\PhpstanMigrator;
use MagoMigrate\Report\MarkdownReport;
use PHPUnit\Framework\TestCase;

final class PhpstanMigratorTest extends TestCase
{
    private function listing(): BridgeListing
    {
        return new BridgeListing(
            ['/project/src', '/elsewhere/lib'],
            6,
            ['App\PHPStan\NoDumpRule'],
            [
                'PHPStan\Rules\Debug\DumpTypeRule' => 'a rule of PHPStan or one of its own extensions',
                'App\PHPStan\ClassRule' => 'virtual node PHPStan\Node\InClassNode is not supported',
            ],
        );
    }

    public function testBridgesCustomRulesAndReportsTheOthers(): void
    {
        $migration = (new PhpstanMigrator())->migrate($this->listing(), '/project', 'vendor/marilena/mago-phpstan-bridge/worker.php', 'phpstan.neon');

        $statuses = array_map(static fn ($translation): array => [$translation->sourceRule, $translation->status], $migration->translations);
        self::assertSame([
            ['App\PHPStan\NoDumpRule', Status::Bridged],
            ['App\PHPStan\ClassRule', Status::Missing],
            ["PHPStan's own rules (level 6)", Status::Missing],
        ], $statuses);
        self::assertSame(['mago-phpstan-bridge leaves it out: virtual node PHPStan\Node\InClassNode is not supported.'], $migration->translations[1]->notes);
        // PHPStan's paths, relative to the project when inside it.
        self::assertSame(['src', '/elsewhere/lib'], $migration->paths);
    }

    public function testWritesTheBridgeAsAnExtensionHost(): void
    {
        $migration = (new PhpstanMigrator())->migrate($this->listing(), '/project', '/opt/bridge/worker.php', '/project/phpstan.neon', ['app'], ['vendor'], '/project');
        $toml = (new ConfigWriter())->write($migration);

        self::assertStringContainsString("[source]\npaths = [\"app\"]\nincludes = [\"vendor\"]\n", $toml);
        self::assertStringContainsString(
            "[extension-hosts.phpstan]\ncommand = [\"php\", \"/opt/bridge/worker.php\"]\nworking-directory = \"/project\"\nenvironment = { MAGO_PHPSTAN_CONFIG = \"/project/phpstan.neon\" }\n",
            $toml,
        );
    }

    public function testCountsBridgedRulesInTheReport(): void
    {
        $markdown = (new MarkdownReport())->render((new PhpstanMigrator())->migrate($this->listing(), '/project', 'worker.php', 'phpstan.neon'));

        self::assertStringContainsString('3 rules: 0 equivalent, 0 approximate, 1 run through mago-phpstan-bridge, 2 without a Mago check.', $markdown);
        self::assertStringContainsString('| App\PHPStan\NoDumpRule | bridged | `analyze:phpstan-bridge/*` |', $markdown);
    }
}
