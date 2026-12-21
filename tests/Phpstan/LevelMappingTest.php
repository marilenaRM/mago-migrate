<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpstan;

use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Phpstan\LevelMapping;
use PHPUnit\Framework\TestCase;

final class LevelMappingTest extends TestCase
{
    public function testAnIdentifierGainsCodesWithTheLevel(): void
    {
        $mapping = new LevelMapping();

        self::assertSame([], $mapping->codesFor('argument.type', 4), 'PHPStan checks argument types from level 5.');
        self::assertNotContains('possibly-null-argument', $mapping->codesFor('argument.type', 7));
        self::assertContains('possibly-null-argument', $mapping->codesFor('argument.type', 8));
        self::assertContains('mixed-argument', $mapping->codesFor('argument.type', 9));
    }

    public function testPatternsMatchDynamicIdentifiers(): void
    {
        $mapping = new LevelMapping();

        self::assertSame(['redundant-isset-check', 'impossible-key-check'], $mapping->codesFor('isset.offset', 1));
        self::assertContains('redundant-comparison', $mapping->codesFor('notIdentical.alwaysTrue', 4));
        self::assertSame([], $mapping->codesFor('unknown.identifier', 10));
        // phpstan/* extensions reuse PHPStan's prefixes: strict-rules' cast.useless and empty.notAllowed are not PHPStan's.
        self::assertSame([], $mapping->codesFor('cast.useless', 10));
        self::assertSame([], $mapping->codesFor('empty.notAllowed', 10));
        self::assertSame([], $mapping->codesFor('booleanAnd.leftNotBoolean', 10));
        self::assertNotSame([], $mapping->codesFor('booleanAnd.leftAlwaysTrue', 4));
    }

    public function testPhpDocBasedCodesFollowTreatPhpDocTypesAsCertain(): void
    {
        $mapping = new LevelMapping();

        self::assertContains('redundant-condition-given-docblock-type', $mapping->codesFor('if.alwaysTrue', 4));
        self::assertNotContains('redundant-condition-given-docblock-type', $mapping->codesFor('if.alwaysTrue', 4, phpDocCertain: false));
    }

    public function testParameterRulesNeedTheirParameter(): void
    {
        $mapping = new LevelMapping();

        self::assertSame([], $mapping->codesFor('property.uninitialized', 10));
        self::assertSame(['uninitialized-property', 'missing-constructor'], $mapping->codesFor('property.uninitialized', 0, ['checkUninitializedProperties' => true]));
    }

    public function testDowngradesWhatALevelChecksLessThanMago(): void
    {
        $mapping = new LevelMapping();

        self::assertSame(Status::Approximate, $this->translation($mapping->translations(1), 'property.notFound')->status, 'Below level 2, PHPStan checks $this only.');
        self::assertSame(Status::Equivalent, $this->translation($mapping->translations(2), 'property.notFound')->status);
        self::assertSame(Status::Approximate, $this->translation($mapping->translations(9), 'argument.type')->status, 'Level 9 reports explicit mixed only.');
        self::assertSame(Status::Equivalent, $this->translation($mapping->translations(10), 'argument.type')->status);
    }

    public function testListsWhatMagoLacks(): void
    {
        $translation = $this->translation((new LevelMapping())->translations(6), 'missingType.iterableValue');

        self::assertSame(Status::Missing, $translation->status);
        self::assertSame([], $translation->magoCodes());
    }

    public function testEveryApproximateIdentifierExplainsItself(): void
    {
        foreach ((new LevelMapping())->translations(LevelMapping::MAX, ['checkUninitializedProperties' => true, 'missingCheckedExceptionInThrows' => true, 'checkMissingOverrideMethodAttribute' => true]) as $translation) {
            if (Status::Equivalent !== $translation->status) {
                self::assertNotSame([], $translation->notes, $translation->sourceRule.' is '.$translation->status->value.' without saying why.');
            }
        }
    }

    /**
     * @param list<Translation> $translations
     */
    private function translation(array $translations, string $identifier): Translation
    {
        foreach ($translations as $translation) {
            if ($identifier === $translation->sourceRule) {
                return $translation;
            }
        }

        self::fail($identifier.' is not translated.');
    }
}
