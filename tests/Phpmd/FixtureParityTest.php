<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpmd;

use MagoMigrate\Extension\PhpmdExtension;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\ParityChecker;
use MagoMigrate\Parity\PhpmdRunner;
use MagoMigrate\Phpmd\Catalogue;
use MagoMigrate\Phpmd\PhpmdMigrator;
use MagoMigrate\Phpmd\RulesetReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs PHPMD and Mago on tests/Fixtures/phpmd: every rule the mapping calls equivalent
 * must report exactly what PHPMD reports, and at least once.
 */
final class FixtureParityTest extends TestCase
{
    private const string WORKSPACE = __DIR__.'/../Fixtures/phpmd';

    private const string EXTENSION = __DIR__.'/../../bin/phpmd-extension';

    /** @var array<string, Comparison>|null */
    private static ?array $comparisons = null;

    /** @var array<string, Translation> */
    private static array $translations = [];

    /**
     * @return iterable<string, array{string}>
     */
    public static function equivalentRules(): iterable
    {
        foreach ((new PhpmdMigrator())->migrate(self::WORKSPACE.'/ruleset.xml', extension: self::EXTENSION)->withStatus(Status::Equivalent) as $translation) {
            yield $translation->sourceRule => [$translation->sourceRule];
        }
    }

    #[DataProvider('equivalentRules')]
    public function testEquivalentRuleReportsWhatPhpmdReports(string $rule): void
    {
        $comparison = self::comparisons()[$rule];

        self::assertSame([$rule], $comparison->sourceRules, 'An equivalent rule must not share its Mago check.');
        self::assertNotSame([], $comparison->matched, 'The fixtures have no case for this rule.');
        self::assertSame([], array_map(static fn ($finding) => $finding->location().' '.$finding->message, $comparison->sourceOnly), 'Only PHPMD reports these.');
        self::assertSame([], array_map(static fn ($finding) => $finding->location().' '.$finding->message, $comparison->magoOnly), 'Only Mago reports these.');
    }

    public function testEveryApproximateRuleExplainsItself(): void
    {
        self::comparisons();

        foreach (self::$translations as $translation) {
            if (Status::Approximate === $translation->status) {
                self::assertNotSame([], $translation->notes, $translation->sourceRule.' is approximate without saying why.');
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function extensionRules(): iterable
    {
        foreach (array_keys(PhpmdExtension::CODES) as $rule) {
            yield $rule => [$rule];
        }
    }

    /** Mago sends an extension rule only the nodes it targets: each must work without the others. */
    #[DataProvider('extensionRules')]
    public function testExtensionRuleWorksAlone(string $rule): void
    {
        self::assertAloneMatchesPhpmd($rule, (new RulesetReader())->read(self::WORKSPACE.'/ruleset.xml')->get($rule)->properties ?? []);
    }

    /** With `maximum`, PHPMD reports above the depth; the fixtures hold classes at it and above it. */
    public function testDepthOfInheritanceWithMaximum(): void
    {
        self::assertAloneMatchesPhpmd('DepthOfInheritance', ['maximum' => '2']);
    }

    /** PHPMD allows a foreach operand, key and value with this property, and the names it lists. */
    public function testUnusedLocalVariableWithProperties(): void
    {
        self::assertAloneMatchesPhpmd('UnusedLocalVariable', ['allow-unused-foreach-variables' => 'true', 'exceptions' => 'once,twice']);
    }

    /**
     * @param array<string, string> $properties
     */
    private static function assertAloneMatchesPhpmd(string $rule, array $properties): void
    {
        $sets = array_filter(['cleancode', 'codesize', 'controversial', 'design', 'naming', 'unusedcode'], static fn (string $set): bool => \in_array($rule, Catalogue::rulesIn($set), true));
        $set = reset($sets);
        $xml = \sprintf('<ruleset name="alone"><rule ref="rulesets/%s.xml/%s"><properties>', $set, $rule);
        foreach ($properties as $name => $value) {
            $xml .= \sprintf('<property name="%s" value="%s"/>', htmlspecialchars($name), htmlspecialchars($value));
        }
        $ruleset = (string) tempnam(sys_get_temp_dir(), 'alone-');
        file_put_contents($ruleset, $xml.'</properties></rule></ruleset>');

        try {
            $migration = (new PhpmdMigrator())->migrate($ruleset, extension: self::EXTENSION);
            $bin = __DIR__.'/../../vendor/bin/';
            $comparisons = (new ParityChecker(new PhpmdRunner($bin.'phpmd'), new MagoRunner($bin.'mago')))->check($migration, $ruleset, (string) realpath(self::WORKSPACE), ['src']);
        } finally {
            unlink($ruleset);
        }

        self::assertNotSame([], $comparisons[0]->matched, 'The rule reports nothing on its own.');
        self::assertTrue($comparisons[0]->isIdentical(), 'The rule reports something else on its own.');
        // The extension writes PHPMD's own messages: the parity matches findings by place, so check the words too.
        self::assertSame(self::messages($comparisons[0]->matched), self::messages($comparisons[0]->matchedMago));
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    private static function messages(array $findings): array
    {
        $messages = array_map(static fn (Finding $finding): string => basename($finding->file).' '.$finding->message, $findings);
        sort($messages);

        return $messages;
    }

    /**
     * @return array<string, Comparison> by source rule
     */
    private static function comparisons(): array
    {
        if (null !== self::$comparisons) {
            return self::$comparisons;
        }

        $ruleset = (string) realpath(self::WORKSPACE.'/ruleset.xml');
        $migration = (new PhpmdMigrator())->migrate($ruleset, extension: self::EXTENSION);
        $bin = __DIR__.'/../../vendor/bin/';
        $checker = new ParityChecker(new PhpmdRunner($bin.'phpmd'), new MagoRunner($bin.'mago'));

        self::$comparisons = [];
        foreach ($checker->check($migration, $ruleset, (string) realpath(self::WORKSPACE), ['src']) as $comparison) {
            foreach ($comparison->sourceRules as $rule) {
                self::$comparisons[$rule] = $comparison;
            }
        }
        foreach ($migration->translations as $translation) {
            self::$translations[$translation->sourceRule] = $translation;
        }

        return self::$comparisons;
    }
}
