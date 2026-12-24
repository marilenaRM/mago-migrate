<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\PropertyMetadata;
use Mago\Sdk\Analyzer\Metadata\TypeMetadata;
use Mago\Sdk\Analyzer\Type\Visibility;

/**
 * What code outside a class sees of its objects, as templates, forms and serializers do.
 */
final class Visible
{
    /**
     * @return array<string, FunctionLikeMetadata> the public instance methods, inherited ones included
     */
    public static function methods(Project $project, string $class): array
    {
        $methods = [];
        foreach ($project->all(MemberKind::Method, $class) as $name => $definer) {
            $method = $project->methods[$definer][$name];
            if (Visibility::Public === $method->visibility && !$method->static) {
                $methods[$name] = $method;
            }
        }

        return $methods;
    }

    /**
     * @return array<string, PropertyMetadata> the public instance properties, inherited ones included
     */
    public static function properties(Project $project, string $class): array
    {
        $properties = [];
        foreach ($project->all(MemberKind::Read, $class) as $name => $definer) {
            $property = $project->properties[$definer][$name];
            if (Visibility::Public === $property->readVisibility && !$property->flags->contains(MetadataFlags::STATIC)) {
                $properties[$name] = $property;
            }
        }

        return $properties;
    }

    /**
     * @return list<string> lowercase names
     */
    public static function classes(?TypeMetadata $type): array
    {
        return null === $type ? [] : array_map(strtolower(...), Types::classes($type->type));
    }
}
