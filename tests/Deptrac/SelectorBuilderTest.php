<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Deptrac;

use MagoMigrate\Deptrac\Config;
use MagoMigrate\Deptrac\LayerResolver;
use MagoMigrate\Deptrac\SelectorBuilder;
use MagoMigrate\Deptrac\Symbol;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SelectorBuilderTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function namespacePatterns(): iterable
    {
        yield 'anchored, any rest' => ['^App\\\\Domain\\\\.*', ['App\\Domain\\**'], ['App\\Domain\\']];
        yield 'anchored, no rest' => ['^App\\\\Domain\\\\', ['App\\Domain\\**'], ['App\\Domain\\']];
        yield 'nested' => ['^App\\\\Domain\\\\Model\\\\.+', ['App\\Domain\\Model\\**'], ['App\\Domain\\Model\\']];
    }

    /**
     * @param list<string> $targets
     * @param list<string> $sources
     */
    #[DataProvider('namespacePatterns')]
    public function testANamespacePatternBecomesAGlob(string $pattern, array $targets, array $sources): void
    {
        $selection = $this->builder(['L' => [['type' => 'classLike', 'value' => $pattern]]], [])->layer('L');

        self::assertSame($targets, $selection->targets);
        self::assertSame($sources, $selection->sources);
        self::assertSame([], $selection->notes);
    }

    public function testAnUnanchoredPatternIsReadAsAPrefix(): void
    {
        $selection = $this->builder(['L' => [['type' => 'classLike', 'value' => 'App\\\\Domain\\\\.*']]], [])->layer('L');

        self::assertSame(['App\\Domain\\**'], $selection->targets);
        self::assertSame(['A pattern without `^` also matches the namespace further into a name; it is read as a prefix.'], $selection->notes);
    }

    public function testAnyOtherPatternIsResolvedAgainstTheClassesFound(): void
    {
        $universe = [
            new Symbol('App\\Agent\\Agent', 'class'),
            new Symbol('App\\Agent\\Toolbox\\Tool', 'class'),
            new Symbol('App\\Agent\\Toolbox\\Event\\Done', 'class'),
            new Symbol('App\\Agent\\Bridge\\Brave\\Search', 'class'),
        ];

        $selection = $this->builder(['Agent' => [['type' => 'classLike', 'value' => '^App\\\\Agent\\\\(?!Bridge\\\\).*']]], $universe)->layer('Agent');

        self::assertSame(['App\\Agent\\*', 'App\\Agent\\Toolbox\\**'], $selection->targets);
        self::assertSame(['App\\Agent*', 'App\\Agent\\Toolbox\\'], $selection->sources);
        self::assertSame(['Resolved against the classes found today: run the migration again when new namespaces join the layer.'], $selection->notes);
    }

    public function testNamesTheClassesOfANamespaceSharedWithAnotherLayer(): void
    {
        $universe = [new Symbol('App\\Ui\\Widget', 'class'), new Symbol('App\\Ui\\Helpers', 'class')];

        $selection = $this->builder(['Ui' => [['type' => 'classLike', 'value' => 'Widget$']]], $universe)->layer('Ui');

        self::assertSame(['App\\Ui\\Widget'], $selection->targets);
        self::assertSame([], $selection->sources);
        self::assertContains('Mago tells dependers apart by namespace only: the 1 of 2 classes of App\\Ui in the layer are not checked as dependers.', $selection->notes);
    }

    public function testWarnsWhenASiblingNamespaceStartsTheSame(): void
    {
        $universe = [new Symbol('App\\Domain\\Model', 'class'), new Symbol('App\\Domain\\Sub\\Deep', 'class'), new Symbol('App\\DomainEvents\\Created', 'class')];

        $selection = $this->builder(['L' => [['type' => 'classLike', 'value' => 'Model$']]], $universe)->layer('L');

        self::assertSame(['App\\Domain*'], $selection->sources);
        self::assertContains('`App\\Domain*` also takes the dependers of App\\DomainEvents.', $selection->notes);
    }

    public function testFiltersByKind(): void
    {
        $universe = [new Symbol('App\\Contract\\Port', 'interface'), new Symbol('App\\Contract\\Adapter', 'class')];

        $selection = $this->builder(['Ports' => [['type' => 'interface', 'value' => '^App\\\\Contract\\\\.*']]], $universe)->layer('Ports');

        self::assertSame(['App\\Contract\\Port'], $selection->targets);
    }

    /**
     * @param array<string, list<array<string, mixed>>> $layers
     * @param list<Symbol>                               $universe
     */
    private function builder(array $layers, array $universe): SelectorBuilder
    {
        $config = new Config('deptrac.yaml', sys_get_temp_dir(), ['src'], [], $layers, [], [], ['class']);

        return new SelectorBuilder(new LayerResolver($config), $config, $universe);
    }
}
