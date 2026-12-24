<?php

declare(strict_types=1);

namespace Shop;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/** Uses that are easily taken for none. */
interface Node
{
    public function render(): string;
}

final class Text implements Node
{
    public function render(): string
    {
        return 'text';
    }
}

/** Only this one is rendered from outside. */
final class Box implements Node
{
    /** @param list<Node> $children */
    public function __construct(private array $children)
    {
    }

    public function render(): string
    {
        $html = '';
        foreach ($this->children as $child) {
            $html .= $child->render();
        }

        return $html;
    }
}

abstract class Figure
{
    public function __construct()
    {
    }
}

final class Circle extends Figure
{
    public function __construct()
    {
        parent::__construct();
    }
}

final class ByName
{
    public const string CONSTANT = 'c';
    public const string LITERAL = 'l';
    public const string CONCATENATED = 'n';
    public const string UNNAMED = 'u';

    public static int $property = 1;

    public static function method(): void
    {
    }
}

final class Referenced
{
    public int $written;
    public static int $shared;

    public function fill(): int
    {
        $written = &$this->written;
        $written = 1;
        $shared = &self::$shared;
        $shared = 2;

        return $this->written & self::$shared;
    }
}

final class Called
{
    public function guarded(): void
    {
    }
}

final class Listeners implements EventSubscriberInterface
{
    private const string METHOD = 'onConstant';
    private const array EVENTS = ['c' => ['onArray', 10]];

    public static function getSubscribedEvents(): array
    {
        return ['a' => self::METHOD] + self::EVENTS;
    }

    public function onConstant(): void
    {
    }

    public function onArray(): void
    {
    }

    public function onNothing(): void
    {
    }
}

/** @param class-string<Figure> $figure */
function uses(string $figure, string $class, object $object): void
{
    (new Box([new Text()]))->render();
    new $figure();
    $class::method();
    echo $class::$property, $class::CONSTANT, \constant('Shop\ByName::LITERAL'), \constant(ByName::class.'::CONCATENATED');
    (new Referenced())->fill();
    if (\is_callable([$object, 'guarded'])) {
        \call_user_func([$object, 'guarded']);
    }
}
