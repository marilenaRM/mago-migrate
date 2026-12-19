<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpmd;

use MagoMigrate\Phpmd\RulesetReader;
use PHPUnit\Framework\TestCase;

final class RulesetReaderTest extends TestCase
{
    public function testReadsBuiltInNames(): void
    {
        $ruleset = (new RulesetReader())->read('cleancode,unusedcode');

        self::assertCount(12, $ruleset->rules);
        self::assertSame([], $ruleset->unsupported);
    }

    public function testRulesetFileOverridesDefaultsAndHonoursExcludes(): void
    {
        $file = $this->write(<<<'XML'
            <?xml version="1.0"?>
            <ruleset name="t" xmlns="http://pmd.sf.net/ruleset/1.0.0">
                <rule ref="rulesets/codesize.xml">
                    <exclude name="NPathComplexity"/>
                </rule>
                <rule ref="rulesets/codesize.xml/CyclomaticComplexity">
                    <priority>1</priority>
                    <properties>
                        <property name="reportLevel" value="5"/>
                        <property name="showClassesComplexity"><value>false</value></property>
                    </properties>
                </rule>
                <rule name="Custom" class="App\Phpmd\CustomRule"/>
                <rule ref="vendor/acme/rules.xml/Other"/>
                <exclude-pattern>*/tests/*</exclude-pattern>
            </ruleset>
            XML);

        $ruleset = (new RulesetReader())->read($file);

        self::assertFalse($ruleset->has('NPathComplexity'));
        $complexity = $ruleset->get('CyclomaticComplexity');
        self::assertNotNull($complexity);
        self::assertSame(5, $complexity->intProperty('reportLevel'));
        self::assertFalse($complexity->boolProperty('showClassesComplexity'));
        self::assertTrue($complexity->boolProperty('showMethodsComplexity'));
        self::assertSame(1, $complexity->priority);
        self::assertSame(['Custom', 'vendor/acme/rules.xml/Other'], $ruleset->unsupported);
        self::assertSame(['*/tests/*'], $ruleset->excludePatterns);
    }

    public function testKeepsARuleReferencedOnItsOwnWhateverTheOrder(): void
    {
        $ruleset = (new RulesetReader())->read($this->write(<<<'XML'
            <ruleset name="t" xmlns="http://pmd.sf.net/ruleset/1.0.0">
                <rule ref="rulesets/codesize.xml/CyclomaticComplexity">
                    <properties><property name="reportLevel" value="5"/></properties>
                </rule>
                <rule ref="rulesets/codesize.xml"/>
            </ruleset>
            XML));

        self::assertSame(5, $ruleset->get('CyclomaticComplexity')?->intProperty('reportLevel'));
    }

    public function testReadsARulesetWithoutItsNamespace(): void
    {
        $ruleset = (new RulesetReader())->read($this->write('<ruleset name="t"><rule ref="rulesets/cleancode.xml"/></ruleset>'));

        self::assertCount(8, $ruleset->rules);
    }

    public function testRejectsAnotherXmlFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new RulesetReader())->read($this->write('<phpunit/>'));
    }

    public function testRejectsAnUnknownName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new RulesetReader())->read('cleancode,nope');
    }

    private function write(string $xml): string
    {
        $file = tempnam(sys_get_temp_dir(), 'ruleset-');
        file_put_contents($file, $xml);
        register_shutdown_function(static fn () => @unlink($file));

        return $file;
    }
}
