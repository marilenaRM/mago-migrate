<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Mago;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Phpmd\PhpmdMigrator;
use PHPUnit\Framework\TestCase;

final class ConfigWriterTest extends TestCase
{
    public function testTranslatesThresholdsAndFillsTheOtherHalfOfASharedRule(): void
    {
        $toml = (new ConfigWriter())->write((new PhpmdMigrator())->migrate('codesize', ['src']));

        self::assertStringContainsString("[source]\npaths = [\"src\"]\n", $toml);
        // PHPMD reports from 10 on, Mago above its threshold; ExcessiveClassComplexity (50) sets the class half.
        self::assertStringContainsString('cyclomatic-complexity = { enabled = true, level = "Error", method-threshold = 9, threshold = 49 }', $toml);
    }

    public function testDisablesTheClassHalfWhenOnlyMethodsAreChecked(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ruleset-');
        file_put_contents($file, '<ruleset name="t" xmlns="http://pmd.sf.net/ruleset/1.0.0"><rule ref="rulesets/codesize.xml/CyclomaticComplexity"/></ruleset>');

        $toml = (new ConfigWriter())->write((new PhpmdMigrator())->migrate($file));
        unlink($file);

        self::assertStringContainsString('method-threshold = 9, threshold = '.Migration::NEVER, $toml);
    }

    public function testReportsUntranslatedPropertiesAndDowngradesTheRule(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ruleset-');
        file_put_contents($file, '<ruleset name="t"><rule ref="rulesets/controversial.xml/CamelCaseMethodName"><properties><property name="allow-underscore" value="true"/></properties></rule></ruleset>');

        $translation = (new PhpmdMigrator())->migrate($file)->translations[0];
        unlink($file);

        self::assertSame(Status::Approximate, $translation->status);
        self::assertSame(['Mago has no equivalent for `allow-underscore=true`.'], $translation->notes);
    }

    public function testWritesEveryLintRuleOfOneSourceRule(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ruleset-');
        file_put_contents($file, '<ruleset name="t"><rule ref="rulesets/controversial.xml/Superglobals"/></ruleset>');

        $toml = (new ConfigWriter())->write((new PhpmdMigrator())->migrate($file));
        unlink($file);

        self::assertStringContainsString('no-global = { enabled = true, level = "Error" }', $toml);
        self::assertStringContainsString('no-request-variable = { enabled = true, level = "Error" }', $toml);
    }

    public function testEscapesStrings(): void
    {
        $toml = (new ConfigWriter())->write(new Migration('test', [], excludes: ['a"b\\c']));

        self::assertStringContainsString('excludes = ["a\"b\\\\c"]', $toml);
    }
}
