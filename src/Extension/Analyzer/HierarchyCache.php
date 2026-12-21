<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Analyzer;

use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;

/**
 * What Mago answered about the class hierarchy, shared by the requests a worker handles.
 */
final class HierarchyCache
{
    /** @var array<string, ClassLikeMetadata|null> project classes by lowercase name, null for any other */
    public array $metadata = [];

    /** @var array<string, array{parents: list<string>, interfaces: list<string>}> by lowercase class name */
    public array $hierarchy = [];

    /** @var array<string, list<string>> direct child classes in the project, by lowercase class name */
    public array $children = [];

    /** @var array<string, list<string>>|null class names, by lowercase short name */
    public ?array $shortNames = null;
}
