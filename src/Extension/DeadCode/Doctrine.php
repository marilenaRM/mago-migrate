<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;

/**
 * What Doctrine reads, writes and calls: mapped properties, repositories, lifecycle callbacks and listeners.
 */
final readonly class Doctrine implements Framework
{
    private const string MAPPING = 'Doctrine\ORM\Mapping\\';
    private const array LIFECYCLE = [self::MAPPING.'PostLoad', self::MAPPING.'PostPersist', self::MAPPING.'PostRemove', self::MAPPING.'PostUpdate', self::MAPPING.'PreFlush', self::MAPPING.'PrePersist', self::MAPPING.'PreRemove', self::MAPPING.'PreUpdate'];

    /** The events: a method with such a name is taken for a listener. */
    private const array EVENTS = ['preRemove', 'postRemove', 'prePersist', 'postPersist', 'preUpdate', 'postUpdate', 'postLoad', 'loadClassMetadata', 'onClassMetadataNotFound', 'preFlush', 'onFlush', 'postFlush', 'onClear', 'postGenerateSchemaTable', 'postGenerateSchema'];

    /** Class attributes whose arguments name the methods called, or the events, which name them too. */
    private const array LISTENERS = ['Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener', 'Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener', 'Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag'];

    public function mark(Roots $roots): void
    {
        $project = $roots->project;
        foreach ($project->classes as $class => $metadata) {
            foreach (self::EVENTS as $event) {
                if (isset($project->methods[$class][strtolower($event)])) {
                    $roots->method($class, $event);
                }
            }
            foreach ($project->methods[$class] ?? [] as $name => $method) {
                if ($roots->has($method->attributes, self::LIFECYCLE)) {
                    $roots->method($class, $name);
                }
            }
            foreach ($roots->attributes($metadata->attributes, self::LISTENERS) as $attribute) {
                foreach ($attribute->arguments as $argument) {
                    $roots->methodsNamedIn($class, $argument->valueType);
                }
            }
            if ($project->is($class, 'Doctrine\ORM\EntityRepository')) {
                $roots->method($class, '__construct');
            }
            if ($project->is($class, 'Doctrine\Common\EventSubscriber') && isset($project->methods[$class]['getsubscribedevents'])) {
                self::markNamedIn($roots, $class);
            }
            $this->markProperties($roots, $class);
            $this->markRepositoryMethods($roots, $metadata);
        }
    }

    /** The methods a subscriber's `getSubscribedEvents()` names. */
    public static function markNamedIn(Roots $roots, string $class): void
    {
        $project = $roots->project;
        $code = Source::text($project->methods[$class]['getsubscribedevents']->location);
        preg_match_all('/([\'"])(\w+)\1/', $code, $strings);
        $methods = $strings[2];
        // Or through a constant: `self::METHOD`.
        preg_match_all('/([\w\\\\]+)::(\w+)\b(?!\s*\()/', $code, $constants, \PREG_SET_ORDER);
        foreach ($constants as [, $owner, $constant]) {
            foreach ($project->named($owner, Member::keyOf(MemberKind::Method, $class, 'getsubscribedevents')) as $named) {
                foreach ($project->definers(MemberKind::Constant, $named, $constant) as $definer) {
                    $metadata = $project->constants[$definer][$constant];
                    $type = $metadata->inferredType ?? $metadata->type?->type;
                    $methods = [...$methods, ...null === $type ? [] : Types::strings($type)];
                }
            }
        }
        foreach ([$class, ...$project->below($class)] as $subscriber) {
            foreach ($methods as $method) {
                $roots->method($subscriber, $method);
            }
        }
    }

    private function markProperties(Roots $roots, string $class): void
    {
        foreach ($roots->project->properties[$class] ?? [] as $name => $property) {
            foreach ($property->attributes as $attribute) {
                if (!str_starts_with(strtolower($attribute->name), strtolower(self::MAPPING))) {
                    continue;
                }
                $roots->property($class, $name);
                foreach ($attribute->arguments as $argument) {
                    foreach ('enumType' === $argument->name && null !== $argument->valueType ? Types::strings($argument->valueType) : [] as $enum) {
                        $roots->every(MemberKind::EnumCase, $enum);
                    }
                }
            }
        }
    }

    /** `#[UniqueEntity(repositoryMethod: …)]` */
    private function markRepositoryMethods(Roots $roots, ClassLikeMetadata $class): void
    {
        foreach ($roots->attributes($class->attributes, [self::MAPPING.'Entity']) as $entity) {
            $repository = $entity->getArgument(0, 'repositoryClass')?->valueType;
            foreach ($roots->attributes($class->attributes, ['Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity']) as $unique) {
                foreach (null === $repository ? [] : Types::strings($repository) as $name) {
                    $roots->methodsNamedIn($name, $unique->getArgument(4, 'repositoryMethod')?->valueType);
                }
            }
        }
    }
}
