<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Arkitect;

use Arkitect\Analyzer\ClassDependency;
use Arkitect\Analyzer\ClassDescription;
use Arkitect\Analyzer\Docblock;
use Arkitect\Analyzer\DocblockParser;
use Arkitect\Analyzer\DocblockParserFactory;
use Arkitect\Analyzer\FullyQualifiedClassName;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use Mago\Sdk\Syntax\TriviaKind;
use MagoMigrate\Extension\ClassLike;
use MagoMigrate\Extension\Nodes;
use PhpParser\ErrorHandler\Collecting;
use PhpParser\NameContext;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Use_;

/**
 * Describes the class-likes of a file as phpArkitect's FileVisitor does, from Mago's tree instead
 * of php-parser's: the same dependencies on the same lines, the same structure.
 *
 * Each class gets two descriptions: the full one, and one with only the dependencies `mago guard`
 * does not see (docblock types, `instanceof`, `catch`, typed constants), for the rules guard checks.
 */
final class DescriptionBuilder
{
    private const array HINT_WRAPPERS = [NodeKind::Hint, NodeKind::NullableHint, NodeKind::UnionHint, NodeKind::IntersectionHint, NodeKind::ParenthesizedHint];

    private const array FUNCTION_LIKES = [NodeKind::Method, NodeKind::Function, NodeKind::Closure, NodeKind::ArrowFunction];

    private static ?DocblockParser $parser = null;

    /** @var array<string, bool> */
    private static array $core = [];

    /** @var array<string, NameContext> by namespace */
    private array $contexts = [];

    public function __construct(
        private readonly SourceFile $file,
        private readonly bool $parseCustomAnnotations = true,
    ) {
    }

    /**
     * @return list<array{Node, ClassDescription, ClassDescription}> each named class-like, its full description and the one guard does not see
     */
    public function describe(string $path): array
    {
        $classes = [];
        foreach (ClassLike::KINDS as $kind) {
            foreach (Nodes::of($this->file, $kind) as $class) {
                $classes[] = $class;
            }
        }
        if ([] === $classes) {
            return [];
        }

        $identifiers = [];
        foreach (Nodes::of($this->file, NodeKind::Identifier) as $identifier) {
            $owner = $this->owner($classes, $identifier);
            if (null !== $owner) {
                $identifiers[$owner->id][] = $identifier;
            }
        }

        $descriptions = [];
        foreach ($classes as $class) {
            $descriptions[] = $this->describeClass($class, $identifiers[$class->id] ?? [], $classes, $path);
        }

        return $descriptions;
    }

    /**
     * @param list<Node> $identifiers
     * @param list<Node> $classes
     *
     * @return array{Node, ClassDescription, ClassDescription}
     */
    private function describeClass(Node $class, array $identifiers, array $classes, string $path): array
    {
        $namespace = Nodes::namespaceAt($this->file, $class->span->start);
        $name = ('' === $namespace ? '' : $namespace.'\\').ClassLike::name($this->file, $class);

        /** @var list<array{string, int, bool}> $dependencies name, line, whether guard sees it */
        $dependencies = [];
        $interfaces = [];
        $extends = [];
        $attributes = [];
        $traits = [];
        $replaced = [];

        // Docblocks first: a property's `@var` class replaces its native type.
        foreach ($this->within($class, NodeKind::Property, $classes) as $property) {
            $type = $this->propertyDocType($property, $namespace);
            if (null !== $type) {
                $replaced[$property->id] = true;
                if ($type instanceof FullyQualified) {
                    $dependencies[] = [$type->toString(), $this->line($property), false];
                }
            }
        }
        foreach (self::FUNCTION_LIKES as $kind) {
            foreach ($this->within($class, $kind, $classes) as $function) {
                $dependencies = [...$dependencies, ...$this->functionDocTypes($function, $namespace)];
            }
        }

        foreach ($identifiers as $identifier) {
            $text = $this->file->getText($identifier);
            if (\in_array(strtolower($text), ['self', 'static', 'parent'], true)) {
                continue;
            }
            $reference = ltrim($this->file->getResolvedName($identifier)->name ?? $text, '\\');
            $parent = $this->file->getParent($identifier);
            if (null === $parent) {
                continue;
            }

            switch ($parent->kind) {
                case NodeKind::Hint:
                    $container = $parent;
                    while (null !== $container && \in_array($container->kind, self::HINT_WRAPPERS, true)) {
                        $container = $this->file->getParent($container);
                    }
                    $dependency = match ($container?->kind) {
                        NodeKind::PlainProperty, NodeKind::HookedProperty => null === ($property = $this->file->getParent($container)) || isset($replaced[$property->id]) ? null : [$reference, $this->line($property), true],
                        NodeKind::FunctionLikeParameter, NodeKind::TryCatchClause, NodeKind::ClassLikeConstant => [$reference, $this->line($container), NodeKind::FunctionLikeParameter === $container->kind],
                        NodeKind::FunctionLikeReturnTypeHint => [$reference, $this->line($identifier), true],
                        default => null,
                    };
                    if (null !== $dependency) {
                        $dependencies[] = $dependency;
                    }

                    break;

                case NodeKind::Expression:
                    $holder = $this->file->getParent($parent);
                    // The class of `new`, `Foo::bar()`, `Foo::BAR` and a binary's left side come first, keywords aside.
                    $first = null;
                    foreach (null === $holder ? [] : $this->file->getChildren($holder) as $child) {
                        if (NodeKind::Keyword !== $child->kind) {
                            $first = $child;

                            break;
                        }
                    }
                    $isFirst = $first?->id === $parent->id;
                    if (null !== $holder && $isFirst && \in_array($holder->kind, [NodeKind::Instantiation, NodeKind::StaticMethodCall, NodeKind::ClassConstantAccess], true)) {
                        $dependencies[] = [$reference, $this->line($holder), true];
                    } elseif (NodeKind::Binary === $holder?->kind && !$isFirst && $this->isInstanceof($holder)) {
                        $dependencies[] = [$reference, $this->line($holder), false];
                    }

                    break;

                case NodeKind::Attribute:
                    $dependencies[] = [$reference, $this->line($parent), true];
                    $attributes[] = $reference;

                    break;

                case NodeKind::TraitUse:
                    $dependencies[] = [$reference, $this->line($identifier), true];
                    $traits[] = $reference;

                    break;

                case NodeKind::Extends:
                    $declaring = $this->file->getParent($parent);
                    if ($declaring?->id === $class->id) {
                        // php-parser starts a class at its attributes; an interface's parents are on their own lines.
                        $dependencies[] = [$reference, $this->line(NodeKind::Interface === $class->kind ? $identifier : $class), true];
                        $extends[] = $reference;
                    } elseif (NodeKind::AnonymousClass === $declaring?->kind) {
                        $dependencies[] = [$reference, $this->line($declaring), true];
                    }

                    break;

                case NodeKind::Implements:
                    $dependencies[] = [$reference, $this->line($identifier), true];
                    if ($this->file->getParent($parent)?->id === $class->id) {
                        $interfaces[] = $reference;
                    }

                    break;
            }
        }

        $kept = [];
        foreach ($dependencies as [$dependency, $line, $seen]) {
            if (!self::isCore($dependency) && self::valid($dependency)) {
                $kept[] = [new ClassDependency($dependency, $line), $seen];
            }
        }

        $modifiers = [];
        foreach ($this->file->getChildren($class) as $child) {
            if (NodeKind::Modifier === $child->kind) {
                $modifiers[] = strtolower($this->file->getText($child));
            }
        }
        $hidden = array_values(array_filter($kept, static fn (array $pair): bool => !$pair[1]));
        $make = fn (bool $all): ClassDescription => new ClassDescription(
            FullyQualifiedClassName::fromString($name),
            self::dependencies($all ? $kept : $hidden),
            self::names($interfaces),
            self::names($extends),
            \in_array('final', $modifiers, true),
            \in_array('readonly', $modifiers, true),
            \in_array('abstract', $modifiers, true),
            NodeKind::Interface === $class->kind,
            NodeKind::Trait === $class->kind,
            NodeKind::Enum === $class->kind,
            $this->docBlocks($class),
            self::names($attributes),
            self::names($traits),
            $path,
        );

        return [$class, $make(true), $make(false)];
    }

    /**
     * The class type a property's docblock gives it in place of its own, as DocblockTypesResolver reads it.
     */
    private function propertyDocType(Node $property, string $namespace): ?Name
    {
        $doc = $this->doc($property);
        if (null === $doc) {
            return null;
        }
        $types = $doc->getVarTagTypes();
        $type = array_pop($types);
        if (\is_string($type) && self::isTypeClass($type)) {
            return $this->resolve($namespace, $type);
        }
        if (!$this->parseCustomAnnotations || $this->hasClassType($property)) {
            return null;
        }
        $annotations = $doc->getDoctrineLikeAnnotationTypes();
        $annotation = array_shift($annotations);

        return \is_string($annotation) && self::isTypeClass($annotation) ? $this->resolve($namespace, $annotation) : null;
    }

    /**
     * The `@param` class of an `array` parameter, the `@return` class of an `array` return type and the
     * `@throws` classes.
     *
     * @return list<array{string, int, bool}>
     */
    private function functionDocTypes(Node $function, string $namespace): array
    {
        [$text, $start] = $this->docComment($function);
        if ('' === $text) {
            return [];
        }
        $doc = self::parser()->parse($text);
        $dependencies = [];

        foreach ($this->file->getChildren($function) as $child) {
            if (NodeKind::FunctionLikeParameterList === $child->kind) {
                foreach ($this->file->getChildren($child) as $parameter) {
                    if (NodeKind::FunctionLikeParameter !== $parameter->kind || !$this->isArrayHint($parameter)) {
                        continue;
                    }
                    $variable = null;
                    foreach ($this->file->getChildren($parameter) as $part) {
                        if (NodeKind::DirectVariable === $part->kind || NodeKind::Variable === $part->kind) {
                            $variable = $this->file->getText($part);
                        }
                    }
                    $type = null === $variable ? null : $doc->getParamTagTypesByName($variable);
                    if (\is_string($type) && self::isTypeClass($type) && ($name = $this->resolve($namespace, $type)) instanceof FullyQualified) {
                        $dependencies[] = [$name->toString(), $this->line($parameter), false];
                    }
                }
            } elseif (NodeKind::FunctionLikeReturnTypeHint === $child->kind && $this->isArrayHint($child)) {
                $types = $doc->getReturnTagTypes();
                $type = array_pop($types);
                if (\is_string($type) && self::isTypeClass($type) && ($name = $this->resolve($namespace, $type)) instanceof FullyQualified) {
                    // The name php-parser makes for it has no line.
                    $dependencies[] = [$name->toString(), -1, false];
                }
            }
        }

        $startLine = ClassLike::line($this->file, $start);
        foreach ($doc->getThrowTagsTypes() as ['type' => $type, 'line' => $line]) {
            $name = str_starts_with($type, '\\') ? new FullyQualified(substr($type, 1)) : $this->resolve($namespace, $type);
            $dependencies[] = [$name->toString(), $startLine + $line - 1, false];
        }

        return $dependencies;
    }

    /** A parameter or return type written `array`, and nothing more. */
    private function isArrayHint(Node $holder): bool
    {
        foreach ($this->file->getChildren($holder) as $child) {
            if (NodeKind::Hint === $child->kind) {
                return 'array' === strtolower($this->file->getText($child));
            }
        }

        return false;
    }

    /** A property typed by a single class name: php-parser's FullyQualified, which annotations do not replace. */
    private function hasClassType(Node $property): bool
    {
        foreach ($this->file->getChildren($property) as $declaration) {
            foreach ($this->file->getChildren($declaration) as $child) {
                if (NodeKind::Hint === $child->kind) {
                    $inner = $this->file->getChildren($child);

                    return 1 === \count($inner) && NodeKind::Identifier === $inner[0]->kind && !\in_array(strtolower($this->file->getText($inner[0])), ['self', 'static', 'parent'], true);
                }
            }
        }

        return false;
    }

    private function resolve(string $namespace, string $type): Name
    {
        return $this->context($namespace)->getResolvedName(new Name($type), Use_::TYPE_NORMAL) ?? new Name($type);
    }

    /**
     * The class aliases of a namespace, as php-parser's NameContext holds them when it reaches its classes.
     */
    private function context(string $namespace): NameContext
    {
        if (isset($this->contexts[$namespace])) {
            return $this->contexts[$namespace];
        }

        $context = new NameContext(new Collecting());
        $context->startNamespace('' === $namespace ? null : new Name($namespace));
        foreach (Nodes::of($this->file, NodeKind::UseItem) as $item) {
            if (Nodes::namespaceAt($this->file, $item->span->start) !== $namespace || !$this->isClassUse($item)) {
                continue;
            }
            $full = null;
            $alias = null;
            foreach ($this->file->getChildren($item) as $child) {
                if (NodeKind::Identifier === $child->kind) {
                    $full = ltrim($this->file->getText($child), '\\');
                } elseif (NodeKind::UseItemAlias === $child->kind) {
                    foreach ($this->file->getChildren($child) as $part) {
                        if (NodeKind::LocalIdentifier === $part->kind) {
                            $alias = $this->file->getText($part);
                        }
                    }
                }
            }
            if (null === $full) {
                continue;
            }
            // A group use's items are relative to its prefix.
            $prefix = $this->groupPrefix($item);
            $full = null === $prefix ? $full : $prefix.'\\'.$full;
            $context->addAlias(new Name($full), $alias ?? (false === ($separator = strrpos($full, '\\')) ? $full : substr($full, $separator + 1)), Use_::TYPE_NORMAL);
        }

        return $this->contexts[$namespace] = $context;
    }

    /** Not a `use function` nor a `use const`. */
    private function isClassUse(Node $item): bool
    {
        foreach ($this->file->getAncestors($item) as $ancestor) {
            if (\in_array($ancestor->kind, [NodeKind::MaybeTypedUseItem, NodeKind::TypedUseItemSequence, NodeKind::TypedUseItemList], true)) {
                foreach ($this->file->getChildren($ancestor) as $child) {
                    if (NodeKind::UseType === $child->kind) {
                        return false;
                    }
                }
            }
            if (NodeKind::Use === $ancestor->kind) {
                return true;
            }
        }

        return true;
    }

    private function groupPrefix(Node $item): ?string
    {
        foreach ($this->file->getAncestors($item) as $ancestor) {
            if (\in_array($ancestor->kind, [NodeKind::TypedUseItemList, NodeKind::MixedUseItemList], true)) {
                foreach ($this->file->getChildren($ancestor) as $child) {
                    if (NodeKind::Identifier === $child->kind) {
                        return trim($this->file->getText($child), '\\');
                    }
                }
            }
            if (NodeKind::Use === $ancestor->kind) {
                break;
            }
        }

        return null;
    }

    /**
     * Every docblock of the class, as phpArkitect collects them for ContainDocBlockLike.
     *
     * @return list<string>
     */
    private function docBlocks(Node $class): array
    {
        $blocks = [];
        [$own] = $this->docComment($class);
        if ('' !== $own) {
            $blocks[] = $own;
        }
        foreach ($this->file->getTrivia() as $trivia) {
            if (TriviaKind::DocBlockComment === $trivia->kind && $class->span->contains($trivia->span)) {
                $blocks[] = $this->file->getText($trivia->span);
            }
        }

        return $blocks;
    }

    private function doc(Node $node): ?Docblock
    {
        [$text] = $this->docComment($node);

        return '' === $text ? null : self::parser()->parse($text);
    }

    /**
     * @return array{string, int} the doc comment before the node and its offset
     */
    private function docComment(Node $node): array
    {
        $text = Nodes::docComment($this->file, $node);
        if ('' === $text) {
            return ['', $node->span->start];
        }
        $offset = strrpos(substr($this->file->contents, 0, $node->span->start), $text);

        return [$text, false === $offset ? $node->span->start : $offset];
    }

    private function isInstanceof(Node $binary): bool
    {
        foreach ($this->file->getChildren($binary) as $child) {
            if (NodeKind::BinaryOperator === $child->kind) {
                return 'instanceof' === strtolower($this->file->getText($child));
            }
        }

        return false;
    }

    /**
     * The named class-like holding the node: an anonymous class's code belongs to the class around it.
     *
     * @param list<Node> $classes
     */
    private function owner(array $classes, Node $node): ?Node
    {
        $owner = null;
        foreach ($classes as $class) {
            if ($class->span->contains($node->span) && (null === $owner || $owner->span->contains($class->span))) {
                $owner = $class;
            }
        }

        return $owner;
    }

    /**
     * @param list<Node> $classes
     *
     * @return list<Node> the nodes of a kind the class holds
     */
    private function within(Node $class, NodeKind $kind, array $classes): array
    {
        return array_values(array_filter(Nodes::of($this->file, $kind), fn (Node $node): bool => $this->owner($classes, $node)?->id === $class->id));
    }

    private function line(Node $node): int
    {
        return ClassLike::line($this->file, $node->span->start);
    }

    private static function isTypeClass(mixed $type): bool
    {
        return \is_string($type) && 1 === preg_match('/^[a-zA-Z0-9_\x7f-\xff\\\\]*[a-zA-Z0-9_\x7f-\xff]$/', $type);
    }

    /**
     * @param list<array{ClassDependency, bool}> $kept
     *
     * @return list<ClassDependency>
     */
    private static function dependencies(array $kept): array
    {
        return array_map(static fn (array $pair): ClassDependency => $pair[0], $kept);
    }

    /**
     * @param list<string> $names
     *
     * @return list<FullyQualifiedClassName>
     */
    private static function names(array $names): array
    {
        $valid = [];
        foreach ($names as $name) {
            if (self::valid($name)) {
                $valid[] = FullyQualifiedClassName::fromString($name);
            }
        }

        return $valid;
    }

    private static function valid(string $name): bool
    {
        return self::isTypeClass($name);
    }

    /** A class PHP has loaded and defines itself: phpArkitect's ClassDescriptionBuilder leaves those out. */
    private static function isCore(string $name): bool
    {
        if (!isset(self::$core[$name])) {
            $loaded = class_exists($name, false) || interface_exists($name, false) || trait_exists($name, false) || enum_exists($name, false);
            self::$core[$name] = $loaded && (new \ReflectionClass($name))->isInternal();
        }

        return self::$core[$name];
    }

    private static function parser(): DocblockParser
    {
        return self::$parser ??= DocblockParserFactory::create();
    }
}
