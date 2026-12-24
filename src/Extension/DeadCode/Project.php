<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\ClassConstantMetadata;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Metadata\ClassLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\EnumCaseMetadata;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\Metadata\MetadataFlags;
use Mago\Sdk\Analyzer\Metadata\PropertyMetadata;
use Mago\Sdk\Analyzer\Type\Visibility;
use Mago\Sdk\SourceLocation;

/**
 * The classes of the analysed paths with the members they declare, and their ancestors outside them.
 * All names are lowercase, but those of constants, cases and properties.
 */
final class Project
{
    /** PHP calls them itself: never reported, and what they use is used. */
    private const array MAGIC = ['__invoke', '__tostring', '__destruct', '__call', '__callstatic', '__get', '__set', '__isset', '__unset', '__sleep', '__wakeup', '__serialize', '__unserialize', '__set_state', '__debuginfo', '__clone'];

    private const int BATCH = 4000;

    /** @var array<string, ClassLikeMetadata> */
    public array $classes = [];

    /** @var list<string> every class-like of `includes` and of the analysed paths, lowercase */
    public array $names = [];

    /** @var array<string, true> the files outside the analysed ones that declare a class */
    public array $otherFiles = [];

    /** @var array<string, ClassLikeMetadata> the ancestors, attributes and traits of `vendor` and PHP */
    public array $foreign = [];

    /** @var array<string, array<string, FunctionLikeMetadata>> the methods each class declares */
    public array $methods = [];

    /** @var array<string, array<string, PropertyMetadata>> */
    public array $properties = [];

    /** @var array<string, array<string, ClassConstantMetadata>> */
    public array $constants = [];

    /** @var array<string, array<string, EnumCaseMetadata>> */
    public array $cases = [];

    /** @var array<string, list<string>> the classes below a class, and those that use a trait */
    private array $descendants = [];

    /** @var array<string, list<array{int, int, string, string}>> file => the start, end, class and name of its methods */
    private array $methodsByFile = [];

    /** @var array<string, list<string>> */
    private array $definers = [];

    public function __construct(Codebase $codebase)
    {
        foreach (array_chunk($codebase->getClassLikeNames(), self::BATCH) as $names) {
            foreach ($codebase->getMultipleClassLikes($names) as $class) {
                if (null === $class || $class->flags->contains(MetadataFlags::BUILTIN)) {
                    continue;
                }
                $this->names[] = strtolower($class->name);
                if ($class->flags->contains(MetadataFlags::USER_DEFINED)) {
                    $this->classes[strtolower($class->name)] = $class;
                } else {
                    $this->otherFiles[(string) $class->location->file] = true;
                }
            }
        }
        $this->readMembers($codebase);

        $foreign = [];
        foreach ($this->classes as $name => $class) {
            $ancestors = self::lower([...$class->parentClasses, ...$class->parentInterfaces]);
            foreach ([...$ancestors, ...self::lower($class->usedTraits)] as $ancestor) {
                $this->descendants[$ancestor][] = $name;
                $foreign[$ancestor] = true;
            }
        }
        foreach ([$this->classes, ...array_values($this->methods), ...array_values($this->properties)] as $annotated) {
            foreach ($annotated as $metadata) {
                foreach ($metadata->attributes as $attribute) {
                    $foreign[strtolower($attribute->name)] = true;
                }
            }
        }
        $this->readForeign($codebase, array_keys(array_diff_key($foreign, $this->classes)));
    }

    /**
     * Every member that may be reported.
     *
     * @return array<string, Member> by key
     */
    public function members(): array
    {
        $members = [];
        $add = static function (Member $member) use (&$members): void {
            $members[$member->key()] = $member;
        };
        foreach ($this->classes as $class => $metadata) {
            if (str_starts_with($class, '{')) {
                continue; // An anonymous class.
            }
            foreach ($this->methods[$class] ?? [] as $name => $method) {
                if (!self::isMagic($name)
                    && !($method->abstract && ClassLikeKind::Trait === $metadata->kind)
                    // Such a constructor denies instantiation.
                    && !('__construct' === $name && Visibility::Private === $method->visibility && [] === $method->parameters)) {
                    $add(new Member(MemberKind::Method, $class, $name, $metadata->originalName.'::'.$method->originalName, $method->nameLocation ?? $method->location));
                }
            }
            foreach ($this->constants[$class] ?? [] as $name => $constant) {
                $add(new Member(MemberKind::Constant, $class, $name, $metadata->originalName.'::'.$name, $constant->location));
            }
            foreach ($this->cases[$class] ?? [] as $name => $case) {
                $add(new Member(MemberKind::EnumCase, $class, $name, $metadata->originalName.'::'.$name, $case->nameLocation));
            }
            foreach ($this->properties[$class] ?? [] as $name => $property) {
                $location = $property->nameLocation ?? $property->location;
                if (null === $location) {
                    continue;
                }
                $label = $metadata->originalName.'::'.$name;
                $add(new Member(MemberKind::Read, $class, $name, $label, $location));
                // A default value is written, and so is what the constructor promotes.
                if (!$property->flags->contains(MetadataFlags::HAS_DEFAULT) && !$property->flags->contains(MetadataFlags::PROMOTED_PROPERTY) && !$property->flags->contains(MetadataFlags::VIRTUAL_PROPERTY)) {
                    $add(new Member(MemberKind::Write, $class, $name, $label, $location));
                }
            }
        }

        return $members;
    }

    public static function isMagic(string $method): bool
    {
        return \in_array($method, self::MAGIC, true);
    }

    /**
     * Where a class gets a member from: itself, else its traits, its parent, its interfaces.
     *
     * @return list<string> the classes of the project that declare it; none when another one does
     */
    public function definers(MemberKind $kind, string $class, string $name): array
    {
        $key = Member::keyOf($kind, $class, $name);
        if (isset($this->definers[$key])) {
            return $this->definers[$key];
        }
        $this->definers[$key] = []; // A cycle ends here.
        $metadata = $this->classes[$class] ?? null;
        if (null === $metadata) {
            return [];
        }
        if ($this->declares($kind, $class, $name)) {
            return $this->definers[$key] = [$class];
        }

        $sources = [self::lower($metadata->usedTraits), null === $metadata->directParentClass ? [] : [strtolower($metadata->directParentClass)], self::lower($metadata->directParentInterfaces)];
        foreach ($sources as $ancestors) {
            $definers = array_merge(...array_map(fn (string $ancestor): array => $this->definers($kind, $ancestor, $name), $ancestors));
            if ([] !== $definers) {
                return $this->definers[$key] = array_values(array_unique($definers));
            }
        }

        return [];
    }

    /**
     * What an access may reach: the member of the class, and those that override it below.
     *
     * @return list<string> member keys
     */
    public function reached(MemberKind $kind, string $class, string $name, bool $below = true): array
    {
        $definers = $this->definers($kind, $class, $name);
        foreach ($below ? $this->below($class) : [] as $descendant) {
            $definers = [...$definers, ...$this->definers($kind, $descendant, $name)];
        }

        return array_map(static fn (string $definer): string => Member::keyOf($kind, $definer, $name), array_values(array_unique($definers)));
    }

    /**
     * @return list<string> the classes of the project below a class, its trait's users included
     */
    public function below(string $class): array
    {
        $seen = [];
        $queue = $this->descendants[$class] ?? [];
        while (null !== $descendant = array_pop($queue)) {
            if (!isset($seen[$descendant])) {
                $seen[$descendant] = true;
                $queue = [...$queue, ...$this->descendants[$descendant] ?? []];
            }
        }

        return array_keys($seen);
    }

    /**
     * @return list<string> the class, its parents, its interfaces, and the traits of them all
     */
    public function lineage(string $class): array
    {
        $lineage = [];
        $queue = [$class];
        while (null !== $name = array_shift($queue)) {
            if (isset($lineage[$name])) {
                continue;
            }
            $lineage[$name] = true;
            $metadata = $this->classes[$name] ?? $this->foreign[$name] ?? null;
            if (null !== $metadata) {
                $queue = [...$queue, ...self::lower([...$metadata->parentClasses, ...$metadata->parentInterfaces, ...$metadata->usedTraits])];
            }
        }

        return array_keys($lineage);
    }

    /** Whether a class is another one or descends from it. */
    public function is(string $class, string $ancestor): bool
    {
        $class = strtolower($class);
        $ancestor = strtolower($ancestor);
        $metadata = $this->classes[$class] ?? $this->foreign[$class] ?? null;

        return $class === $ancestor || (null !== $metadata && \in_array($ancestor, self::lower([...$metadata->parentClasses, ...$metadata->parentInterfaces]), true));
    }

    /**
     * The members a class has from the project: its own, its traits' and its parents'.
     *
     * @return array<string, string> name => the class that declares it
     */
    public function all(MemberKind $kind, string $class): array
    {
        $members = [];
        foreach ($this->lineage($class) as $ancestor) {
            foreach (array_keys($this->declared($kind, $ancestor)) as $name) {
                $members[$name] ??= $ancestor;
            }
        }

        return $members;
    }

    /** The method around a position. */
    public function methodAt(string $file, int $offset): ?string
    {
        foreach ($this->methodsByFile[$file] ?? [] as [$start, $end, $class, $name]) {
            if ($start <= $offset && $offset < $end) {
                return Member::keyOf(MemberKind::Method, $class, $name);
            }
        }

        return null;
    }

    /**
     * The classes a name in the code may stand for: the imports are not looked up, so any with that short name.
     *
     * @param string      $subject `Class` or `Class::member`; the class may be `self`, `static` or `parent`
     * @param string|null $source  the key of the method the name is in
     *
     * @return list<string> the subject with the class's full name
     */
    public function named(string $subject, ?string $source): array
    {
        $parts = explode('::', $subject, 2);
        $member = $parts[1] ?? null;
        $class = strtolower(ltrim($parts[0], '\\'));
        if (isset($this->classes[$class])) {
            $classes = [$class];
        } elseif (\in_array($class, ['self', 'static', 'parent'], true)) {
            $classes = null === $source ? [] : [substr($source, strpos($source, ' ') + 1, strpos($source, '::') - strpos($source, ' ') - 1)];
        } else {
            $short = '\\'.substr($class, (int) strrpos('\\'.$class, '\\'));
            $classes = array_values(array_filter(array_keys($this->classes), static fn (string $name): bool => str_ends_with('\\'.$name, $short)));
        }

        return array_map(static fn (string $class): string => null === $member ? $class : $class.'::'.$member, $classes);
    }

    /**
     * @return array<string, FunctionLikeMetadata|PropertyMetadata|ClassConstantMetadata|EnumCaseMetadata>
     */
    private function declared(MemberKind $kind, string $class): array
    {
        return match ($kind) {
            MemberKind::Method => $this->methods[$class] ?? [],
            MemberKind::Constant => $this->constants[$class] ?? [],
            MemberKind::EnumCase => $this->cases[$class] ?? [],
            MemberKind::Read, MemberKind::Write => $this->properties[$class] ?? [],
        };
    }

    public function declares(MemberKind $kind, string $class, string $name): bool
    {
        return isset($this->declared($kind, $class)[$name]);
    }

    private function readMembers(Codebase $codebase): void
    {
        $identifiers = [[], [], [], []];
        foreach ($this->classes as $name => $class) {
            foreach ([$class->methods, $class->properties, $class->constants, $class->enumCases] as $index => $members) {
                foreach ($members as $member) {
                    $identifiers[$index][] = new MemberIdentifier($name, $member);
                }
            }
        }
        $readers = [$codebase->getMultipleMethods(...), $codebase->getMultipleProperties(...), $codebase->getMultipleClassConstants(...), $codebase->getMultipleEnumCases(...)];
        foreach ($identifiers as $index => $all) {
            foreach (array_chunk($all, self::BATCH) as $batch) {
                foreach ($readers[$index]($batch) as $position => $metadata) {
                    $class = $batch[$position]->class;
                    $member = $batch[$position]->member;
                    // Mago also lists the constants and properties a class inherits. A property with a default value only has a name's location.
                    $location = $metadata instanceof PropertyMetadata ? $metadata->location ?? $metadata->nameLocation : $metadata?->location;
                    if (null === $metadata || !$this->contains($class, $location)) {
                        continue;
                    }
                    if ($metadata instanceof FunctionLikeMetadata) {
                        $this->methods[$class][$member] = $metadata;
                        $span = $metadata->location->span;
                        $this->methodsByFile[(string) $metadata->location->file][] = [$span->start, $span->end, $class, $member];
                    } elseif ($metadata instanceof PropertyMetadata) {
                        $this->properties[$class][$member] = $metadata;
                    } elseif ($metadata instanceof ClassConstantMetadata) {
                        $this->constants[$class][$member] = $metadata;
                    } elseif ($metadata instanceof EnumCaseMetadata) {
                        $this->cases[$class][$member] = $metadata;
                    }
                }
            }
        }
    }

    private function contains(string $class, ?SourceLocation $location): bool
    {
        $around = $this->classes[$class]->location;

        return null !== $location && $around->file === $location->file && $around->span->start <= $location->span->start && $location->span->end <= $around->span->end;
    }

    /**
     * @param list<string> $names
     */
    private function readForeign(Codebase $codebase, array $names): void
    {
        while ([] !== $names) {
            $next = [];
            foreach ($codebase->getMultipleClassLikes($names) as $index => $class) {
                if (null !== $class) {
                    $this->foreign[$names[$index]] = $class;
                    $next = [...$next, ...self::lower([...$class->parentClasses, ...$class->parentInterfaces, ...$class->usedTraits])];
                }
            }
            $names = array_values(array_diff(array_unique($next), array_keys($this->foreign), array_keys($this->classes), $names));
        }
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private static function lower(array $names): array
    {
        return array_map(strtolower(...), $names);
    }
}
