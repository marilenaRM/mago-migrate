<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpcs;

use MagoMigrate\Phpcs\RulesetReader;
use PHPUnit\Framework\TestCase;

final class RulesetReaderTest extends TestCase
{
    private const string PHPCS = __DIR__.'/../../vendor/bin/phpcs';

    public function testAStandardIsExpandedWithItsPropertiesAndSilencedMessages(): void
    {
        $ruleset = (new RulesetReader(self::PHPCS))->read('PSR12');

        self::assertSame('PSR12', $ruleset->source);
        self::assertTrue($ruleset->has('PSR1.Classes.ClassDeclaration'), 'PSR12 includes PSR1.');
        self::assertSame(120, $ruleset->get('Generic.Files.LineLength')?->int('lineLimit'));
        self::assertTrue($ruleset->get('Squiz.ControlStructures.ForLoopDeclaration')?->bool('ignoreNewlines'));
        self::assertFalse($ruleset->get('Generic.PHP.DisallowShortOpenTag')?->runs('EchoFound'));
        self::assertTrue($ruleset->get('Generic.PHP.DisallowShortOpenTag')->runs('Found'));
        self::assertTrue($ruleset->warnings);
    }

    public function testAProjectRuleset(): void
    {
        $directory = (string) realpath(__DIR__.'/../Fixtures/phpcs/project');
        $ruleset = (new RulesetReader(self::PHPCS))->read($directory.'/phpcs.xml');

        self::assertSame('phpcs.xml', $ruleset->source);
        self::assertSame([$directory.'/src'], $ruleset->paths);
        self::assertSame(['*/Generated/*', 'src/(A|B)\.php$'], $ruleset->excludePatterns);
        self::assertFalse($ruleset->has('PSR2.Methods.MethodDeclaration'), 'Excluded as a whole.');
        self::assertSame(['IncorrectOrder'], $ruleset->get('PSR12.Files.FileHeader')?->silenced);
        self::assertSame(100, $ruleset->get('Generic.Files.LineLength')?->int('lineLimit'));
        self::assertSame(['*/Legacy/*'], $ruleset->get('Squiz.PHP.Eval')?->excludePatterns);
        self::assertSame(['Missing'], $ruleset->get('Squiz.Commenting.FunctionComment')?->only);
        self::assertTrue($ruleset->has('Custom.Naming.NoFoo'));
    }

    public function testAnUnknownStandard(): void
    {
        $this->expectException(\RuntimeException::class);
        (new RulesetReader(self::PHPCS))->read('NoSuchStandard');
    }
}
