<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Doctrine\ORM\Mapping\ClassMetadata;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\NodeAnalysisHook;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Analyzer\Type\AtomicType;
use Mago\Sdk\Analyzer\Type\IterableType;
use Mago\Sdk\Analyzer\Type\KeyedArrayType;
use Mago\Sdk\Analyzer\Type\ListType;
use Mago\Sdk\Analyzer\Type\NamedObjectType;
use Mago\Sdk\Analyzer\Type\SimpleAtomicTypeKind;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\SourceLocation;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use MagoMigrate\Extension\ClassLike;
use MagoMigrate\Extension\Nodes;

/**
 * phpstan-doctrine's rules on a mapped class: EntityNotFinalRule, EntityConstructorNotFinalRule,
 * EntityMappingExceptionRule, EntityColumnRule and EntityRelationRule.
 */
final readonly class EntityClasses implements NodeAnalysisHook
{
    public const string FINAL_ENTITY = 'final-entity';
    public const string FINAL_CONSTRUCTOR = 'final-constructor';
    public const string MAPPING = 'invalid-mapping';
    public const string COLUMN = 'column-type';
    public const string ENUM = 'enum-type';
    public const string UNKNOWN_TYPE = 'unknown-type';
    public const string ASSOCIATION = 'association-type';

    private const string COLLECTION = 'Doctrine\Common\Collections\Collection';

    public function __construct(
        private Metadata $metadata,
        private Settings $settings,
    ) {
    }

    public function getTargets(): array
    {
        return [NodeKind::Class_];
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::TargetSubtree, FileAnalysisRequirement::SourceText];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        $file = $context->source;
        $name = ltrim(Nodes::namespaceAt($file, $context->node->span->start).'\\'.ClassLike::name($file, $context->node), '\\');
        if (!$this->metadata->isMapped($name)) {
            return;
        }

        $head = self::head($file, $context->node);
        $error = $this->metadata->error($name);
        if (null !== $error && '' !== $error) {
            $context->report(Level::Error, self::MAPPING, Issue::new($error, $head));
        }

        $metadata = $this->metadata->of($name);
        if (true !== $metadata?->isEmbeddedClass) {
            $this->checkFinal($context, $name, $head);
        }
        if (null !== $metadata) {
            $this->checkProperties($context, $metadata);
        }
    }

    private function checkFinal(NodeAnalysisContext $context, string $name, Span $head): void
    {
        $file = $context->source;
        if (self::isFinal($file, $context->node) && !$this->metadata->hasNativeLazyObjects()) {
            $context->report(Level::Error, self::FINAL_ENTITY, Issue::new(\sprintf('Entity class %s is final, which can cause problems with proxies.', $name), $head));
        }
        foreach (ClassLike::members($file, $context->node) as $member) {
            if (NodeKind::Method === $member->kind && '__construct' === strtolower(ClassLike::name($file, $member)) && self::isFinal($file, $member)) {
                $context->report(Level::Error, self::FINAL_CONSTRUCTOR, Issue::new(\sprintf('The constructor of class %s is final, which can cause problems with proxies.', $name), self::head($file, $member)));
            }
        }
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function checkProperties(NodeAnalysisContext $context, ClassMetadata $metadata): void
    {
        $class = $metadata->getName();
        $spans = self::propertySpans($context->source, $context->node);
        foreach ((new \ReflectionClass($class))->getProperties() as $reflection) {
            $name = $reflection->getName();
            // An inherited property is checked with the class that declares it, a trait's with each class that uses it.
            if ($reflection->getDeclaringClass()->getName() !== $class || (!isset($metadata->fieldMappings[$name]) && !isset($metadata->associationMappings[$name]))) {
                continue;
            }
            $property = $context->codebase->getProperty($class, '$'.$name);
            $type = $property?->type?->type;
            $location = isset($spans[$name]) ? new SourceLocation(null, $spans[$name]) : $property->location ?? self::traitLocation($context, new \ReflectionClass($class), $name) ?? new SourceLocation(null, self::head($context->source, $context->node));
            if (null === $type || Types::isMixed($type) || Types::isNever($type)) {
                continue;
            }

            $report = static function (string $code, string $message) use ($context, $class, $name, $location): void {
                $context->report(Level::Error, $code, Issue::at(\sprintf('Property %s::$%s%s', $class, $name, $message), $location));
            };
            if (isset($metadata->fieldMappings[$name])) {
                $this->checkColumn($context, $metadata, $name, $type, $report);
            } elseif ($metadata->isCollectionValuedAssociation($name)) {
                $this->checkCollection($context, $metadata->getAssociationTargetClass($name), $type, $report);
            } else {
                $this->checkReference($context, $metadata, $name, $type, $report);
            }
        }
    }

    /**
     * Mago places a trait's property in the trait only.
     *
     * @param \ReflectionClass<object> $class
     */
    private static function traitLocation(NodeAnalysisContext $context, \ReflectionClass $class, string $name): ?SourceLocation
    {
        foreach ($class->getTraits() as $trait) {
            if ($trait->hasProperty($name)) {
                $file = $context->codebase->getTrait($trait->getName())?->location->file;
                $location = $context->codebase->getProperty($trait->getName(), '$'.$name)?->nameLocation;
                if (null === $file || null === $location) {
                    return self::traitLocation($context, $trait, $name);
                }
                // From its attributes on, as for a class's own.
                $start = Source::statementStart((string) file_get_contents((string) $trait->getFileName()), $location->span->start);

                return new SourceLocation($file, new Span($start, $location->span->end));
            }
        }

        return null;
    }

    /**
     * @param ClassMetadata<object>          $metadata
     * @param \Closure(string, string): void $report
     */
    private function checkColumn(NodeAnalysisContext $context, ClassMetadata $metadata, string $name, Type $type, \Closure $report): void
    {
        // An array with Doctrine ORM 2, an object with public properties with Doctrine ORM 3.
        /** @var array{type: string, nullable?: bool|null, enumType?: class-string|null, options?: array<string, mixed>|null} $mapping */
        $mapping = (array) $metadata->fieldMappings[$name];
        $types = ColumnTypes::of($mapping['type']);
        if (null === $types) {
            if ($this->settings->reportUnknownTypes) {
                $report(self::UNKNOWN_TYPE, \sprintf(': the Doctrine type "%s" is not known, its values are not checked.', $mapping['type']));
            }

            return;
        }
        [$given, $taken] = $types;

        $values = $mapping['options']['values'] ?? null;
        if (isset($mapping['enumType'])) {
            [$given, $taken] = $this->enumTypes($context, $mapping['enumType'], $given, $taken, $report);
        } elseif ('enum' === $mapping['type'] && \is_array($values) && [] !== $values && $values === array_filter($values, \is_string(...))) {
            $literals = array_values(array_map(Type::literalString(...), $values));
            $given = $taken = \count($literals) > 1 ? Type::union(...$literals) : $literals[0];
        }

        $nullable = true === ($mapping['nullable'] ?? false);
        if ($nullable) {
            $given = Types::isNever($given) ? Type::null() : Types::nullable($given);
            $taken = Types::nullable($taken);
        }

        // Doctrine's arrays do not tell what they hold: a more precise property is not a mismatch.
        $expected = self::isOpaqueArray($types[0]) ? self::opaque($type) : $type;
        if (!Types::isNever($given) && !$context->types->isContainedBy($given, $expected)) {
            $report(self::COLUMN, self::databaseContains($given, $type));
        }

        $identifier = ClassMetadata::GENERATOR_TYPE_NONE !== $metadata->generatorType && \in_array($name, MappedProperties::identifiers($metadata), true);
        $held = $this->settings->allowNullablePropertyForRequiredField || ($identifier && !$nullable) ? Types::without($type, SimpleAtomicTypeKind::Null) : $type;
        if (!Types::isMixed($taken) && !$context->types->isContainedBy($held, $taken)) {
            $report(self::COLUMN, self::propertyContains($held, $taken));
        }
    }

    /**
     * The types of a column that holds the values of a backed enum, one or a list of them.
     *
     * @param class-string                   $enum
     * @param \Closure(string, string): void $report
     *
     * @return array{Type, Type}
     */
    private function enumTypes(NodeAnalysisContext $context, string $enum, Type $given, Type $taken, \Closure $report): array
    {
        $case = Type::namedObject($enum);
        $list = $given->atomicTypes[0] instanceof ListType;
        $value = $list ? Type::string() : $given;
        $backing = enum_exists($enum) ? (string) (new \ReflectionEnum($enum))->getBackingType() : '';
        if ('' !== $backing) {
            $backingType = 'int' === $backing ? Type::int() : Type::string();
            if (!$context->types->equals($backingType, $value) || (!$list && !$context->types->equals($backingType, $taken))) {
                $report(self::ENUM, \sprintf(' type mapping mismatch: backing type %s of enum %s does not match %s type %s.', $backing, $enum, $list ? 'value' : 'database', $list ? 'string' : $taken));
            }
        }

        return $list ? [Type::list($case), Type::array(Types::arrayKey(), $case)] : [$case, $case];
    }

    /**
     * @param ClassMetadata<object>          $metadata
     * @param \Closure(string, string): void $report
     */
    private function checkReference(NodeAnalysisContext $context, ClassMetadata $metadata, string $name, Type $type, \Closure $report): void
    {
        $columns = ((array) $metadata->associationMappings[$name])['joinColumns'] ?? [];
        $column = (array) ($columns[0] ?? []);
        $target = Type::namedObject($metadata->getAssociationTargetClass($name));
        if (!\in_array($name, MappedProperties::identifiers($metadata), true) && ($column['nullable'] ?? true)) {
            $target = Types::nullable($target);
        }

        if (!$context->types->isContainedBy($target, $type)) {
            $report(self::ASSOCIATION, self::databaseContains($target, $type));
        }
        $held = $this->settings->allowNullablePropertyForRequiredField ? Types::without($type, SimpleAtomicTypeKind::Null) : $type;
        if (!$context->types->isContainedBy($held, $target)) {
            $report(self::ASSOCIATION, self::propertyContains($held, $target));
        }
    }

    /**
     * Doctrine gives a Collection of the target, whatever its keys. The property's parts are compared one
     * by one: a class that names no type argument accepts any collection, and may hold anything.
     *
     * @param \Closure(string, string): void $report
     */
    private function checkCollection(NodeAnalysisContext $context, string $target, Type $type, \Closure $report): void
    {
        $entity = Type::namedObject($target);
        $given = Type::namedObject(self::COLLECTION, Types::arrayKey(), $entity);
        $atomics = ($this->settings->allowNullablePropertyForRequiredField ? Types::without($type, SimpleAtomicTypeKind::Null) : $type)->atomicTypes;
        // The old notation `Collection|Entity[]` is a collection of the entity, not a union.
        $described = null;
        if ([] !== array_filter($atomics, static fn (AtomicType $atomic): bool => $atomic instanceof NamedObjectType && self::COLLECTION === $atomic->name)) {
            foreach ($atomics as $index => $atomic) {
                if ($atomic instanceof KeyedArrayType || $atomic instanceof ListType) {
                    $described = $atomic instanceof ListType ? $atomic->elementType : $atomic->valueType;
                    unset($atomics[$index]);
                }
            }
        }

        $accepted = false;
        $fits = true;
        foreach ($atomics as $atomic) {
            $container = $atomic instanceof NamedObjectType ? Type::namedObject($atomic->name) : Type::fromAtomic($atomic);
            $value = match (true) {
                $atomic instanceof IterableType => $atomic->valueType,
                $atomic instanceof NamedObjectType && null !== $atomic->parameters && [] !== $atomic->parameters => $atomic->parameters[array_key_last($atomic->parameters)],
                default => null,
            };
            $value = null === $value || Types::isMixed($value) ? $described : $value;
            $accepted = $accepted || (
                ($atomic instanceof IterableType || $context->types->isContainedBy(Type::namedObject(self::COLLECTION), $container))
                && (null === $value || $context->types->isContainedBy($entity, $value))
            );
            $fits = $fits && $atomic instanceof NamedObjectType
                && $context->types->isContainedBy($container, Type::namedObject(self::COLLECTION))
                && null !== $value && $context->types->isContainedBy($value, $entity);
        }

        if (!$accepted) {
            $report(self::ASSOCIATION, self::databaseContains($given, $type));
        }
        if (!$fits) {
            $report(self::ASSOCIATION, self::propertyContains($type, $given));
        }
    }

    private static function databaseContains(Type $given, Type $type): string
    {
        return \sprintf(' type mapping mismatch: database can contain %s but property expects %s.', $given, $type);
    }

    private static function propertyContains(Type $type, Type $taken): string
    {
        return \sprintf(' type mapping mismatch: property can contain %s but database expects %s.', $type, $taken);
    }

    private static function isOpaqueArray(Type $type): bool
    {
        $atomic = $type->atomicTypes[0];

        return $atomic instanceof KeyedArrayType && null !== $atomic->valueType && Types::isMixed($atomic->valueType);
    }

    /** The type with arrays of anything in place of its arrays. */
    private static function opaque(Type $type): Type
    {
        $array = Type::array(Types::arrayKey(), Type::mixed())->atomicTypes[0];

        return Types::of(array_map(static fn (AtomicType $atomic): AtomicType => $atomic instanceof KeyedArrayType || $atomic instanceof ListType ? $array : $atomic, $type->atomicTypes));
    }

    private static function isFinal(SourceFile $file, Node $node): bool
    {
        foreach ($file->getChildren($node) as $child) {
            if (NodeKind::Modifier === $child->kind && 'final' === strtolower($file->getText($child))) {
                return true;
            }
        }

        return false;
    }

    /** A declaration down to its name, its attributes included: where PHPStan reports it. */
    private static function head(SourceFile $file, Node $node): Span
    {
        foreach ($file->getChildren($node) as $child) {
            if (NodeKind::LocalIdentifier === $child->kind) {
                return new Span($node->span->start, $child->span->end);
            }
        }

        return $node->span;
    }

    /**
     * @return array<string, Span> the declarations in the class body, attributes included, by property name
     */
    private static function propertySpans(SourceFile $file, Node $class): array
    {
        $spans = [];
        foreach (ClassLike::members($file, $class) as $member) {
            if (NodeKind::Property === $member->kind && 1 === preg_match('/\$(\w+)/', self::withoutAttributes($file, $member), $name)) {
                $spans[$name[1]] = $member->span;
            }
        }

        return $spans;
    }

    private static function withoutAttributes(SourceFile $file, Node $property): string
    {
        $start = $property->span->start;
        foreach ($file->getDescendants($property, NodeKind::AttributeList) as $attributes) {
            $start = max($start, $attributes->span->end);
        }

        return $file->getText(new Span($start, $property->span->end));
    }
}
