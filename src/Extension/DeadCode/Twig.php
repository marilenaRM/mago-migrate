<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

/**
 * The filters, functions and tests a method declares by attribute. Mago itself follows the callables given to `TwigFilter` and the like.
 */
final readonly class Twig implements Framework
{
    private const array ATTRIBUTES = ['Twig\Attribute\AsTwigFilter', 'Twig\Attribute\AsTwigFunction', 'Twig\Attribute\AsTwigTest'];

    public function mark(Roots $roots): void
    {
        foreach ($roots->project->methods as $class => $methods) {
            foreach ($methods as $name => $method) {
                if ($roots->has($method->attributes, self::ATTRIBUTES)) {
                    $roots->method($class, $name);
                }
            }
        }
    }

    /** A template may use any public member of an object it gets, and of those they return. */
    public static function markObject(Roots $roots, string $class): void
    {
        $project = $roots->project;
        $seen = [];
        $queue = [strtolower($class)];
        while (null !== $name = array_pop($queue)) {
            if (isset($seen[$name]) || !isset($project->classes[$name])) {
                continue;
            }
            $seen[$name] = true;
            foreach (Visible::methods($project, $name) as $method => $metadata) {
                if (!str_starts_with($method, '__')) {
                    $roots->method($name, $method);
                    $queue = [...$queue, ...Visible::classes($metadata->returnType ?? $metadata->declaredReturnType)];
                }
            }
            foreach (Visible::properties($project, $name) as $property => $metadata) {
                $roots->property($name, $property, write: false);
                $queue = [...$queue, ...Visible::classes($metadata->type ?? $metadata->declaredType)];
            }
        }
    }
}
