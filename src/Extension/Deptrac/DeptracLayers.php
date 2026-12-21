<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Deptrac;

use Mago\Sdk\Analyzer\AfterFileAnalysisContext;
use Mago\Sdk\Analyzer\AfterFileAnalysisHook;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Metadata\ClassLikeKind;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use Mago\Sdk\Span;
use MagoMigrate\Deptrac\Config;
use MagoMigrate\Deptrac\LayerResolver;
use MagoMigrate\Deptrac\Symbol;
use MagoMigrate\Extension\ClassLike;
use MagoMigrate\Extension\Nodes;
use phpDocumentor\Reflection\Types\Context;
use phpDocumentor\Reflection\Types\ContextFactory;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;

/**
 * Checks the Deptrac layers where `mago guard` cannot: docblock types, `instanceof` and `catch`,
 * classes it cannot tell apart from their namespace, layers it cannot select, and private classes.
 * Reports in Deptrac's words: `A must not depend on B (Layer on Other)`.
 */
final class DeptracLayers implements Plugin, AfterFileAnalysisHook
{
    public const string PLUGIN = 'mago-migrate-deptrac';

    public const string CODE = 'deptrac-layer';

    public const string ISSUE_CODE = self::PLUGIN.'/'.self::CODE;

    /** The kinds of dependency `mago guard` reports. */
    private const string CODE_REFERENCE = 'code';

    /** @var array<string, array<string, bool>> layers by class, once resolved: a finished answer holds for every request */
    private array $layers = [];

    /** @var array<string, list<string>> */
    private array $allowed = [];

    private readonly DocTypes $docTypes;

    /** @var \WeakMap<SourceFile, array<string, Context>>|null */
    private ?\WeakMap $contexts = null;

    /**
     * @param list<string> $unguarded classes `mago guard` cannot check as dependers
     * @param list<string> $untranslated layers with no guard restriction
     */
    public function __construct(
        private readonly Config $config,
        private readonly array $unguarded = [],
        private readonly array $untranslated = [],
    ) {
        $this->docTypes = new DocTypes();
    }

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(self::PLUGIN, 'Deptrac layers for Mago', 'Deptrac layer rules mago guard cannot check.', [], true);
    }

    public function register(PluginRegistry $registry): void
    {
        $registry->registerAfterFileAnalysisHook($this);
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::SourceText];
    }

    public function afterFileAnalysis(AfterFileAnalysisContext $context): void
    {
        $file = $context->analysis->getSourceFile();
        // A request's codebase serves that request only: the hierarchy is made for each one.
        $hierarchy = new CodebaseHierarchy($context->codebase);
        $resolver = new LayerResolver($this->config, $hierarchy);
        $path = realpath($file->path) ?: $file->path;

        foreach ($file->getNodes() as $class) {
            if (!\in_array($class->kind, ClassLike::KINDS, true)) {
                continue;
            }
            $name = $this->fullName($file, $class);
            $own = $this->layersOf($resolver, new Symbol($name, self::kind($class), $path));
            if ([] === $own) {
                continue;
            }
            $guarded = !\in_array($name, $this->unguarded, true);

            foreach ($this->references($file, $class) as [$dependency, $kind, $span]) {
                // Deptrac's skip_violations hold for every kind of reference.
                if (strtolower($dependency) === strtolower($name) || \in_array($dependency, $this->config->skipViolations[$name] ?? [], true)) {
                    continue;
                }
                $metadata = $hierarchy->metadata($dependency);
                $dependent = new Symbol($dependency, null === $metadata ? null : self::metadataKind($metadata->kind), null === $metadata?->location->file ? null : (realpath($metadata->location->file) ?: $metadata->location->file));
                foreach ($own as $layer => $_) {
                    foreach ($this->layersOf($resolver, $dependent) as $other => $public) {
                        if ($other === $layer) {
                            continue;
                        }
                        $allowed = \in_array($other, $this->allowedLayers($layer), true);
                        if ($allowed && $public) {
                            continue;
                        }
                        // `mago guard` reports this one.
                        if (!$allowed && self::CODE_REFERENCE === $kind && $guarded && !\in_array($layer, $this->untranslated, true) && !\in_array($other, $this->untranslated, true)) {
                            continue;
                        }
                        $context->report(Level::Error, self::CODE, Issue::new(\sprintf('%s must not depend on %s (%s on %s)', $name, $dependency, $layer, $other), $span));
                    }
                }
            }
        }
    }

    /**
     * @return array<string, bool>
     */
    private function layersOf(LayerResolver $resolver, Symbol $symbol): array
    {
        // A class first met as a dependency may lack the kind and file its own file gives it.
        return $this->layers[strtolower($symbol->name)."\0".$symbol->kind."\0".$symbol->file] ??= $resolver->layersOf($symbol);
    }

    /**
     * @return list<string>
     */
    private function allowedLayers(string $layer): array
    {
        return $this->allowed[$layer] ??= $this->config->allowedLayers($layer);
    }

    /**
     * The classes a class-like names, with the kind of reference and where Deptrac reports it.
     *
     * @return list<array{string, string, Span}>
     */
    private function references(SourceFile $file, Node $class): array
    {
        $references = [];
        foreach ($file->getDescendants($class, NodeKind::Identifier) as $identifier) {
            if ($this->outside($file, $identifier, $class) || !$this->isClassReference($file, $identifier)) {
                continue;
            }
            $name = ltrim($file->getResolvedName($identifier)->name ?? $file->getText($identifier), '\\');
            $catch = $this->catchClause($file, $identifier, $class);
            if (null !== $catch) {
                $references[] = [$name, 'catch', $catch->span];
            } elseif ($this->isInstanceof($file, $identifier)) {
                $references[] = [$name, 'instanceof', $identifier->span];
            } else {
                $references[] = [$name, self::CODE_REFERENCE, $identifier->span];
            }
        }

        $classDoc = $this->doc($file, $class);
        $templates = null === $classDoc ? [] : $this->docTypes->ignoredNames($classDoc);
        if (null !== $classDoc) {
            $types = [];
            foreach ($classDoc->getMethodTagValues() as $method) {
                foreach ($method->parameters as $parameter) {
                    if (null !== $parameter->type) {
                        $types[] = $parameter->type;
                    }
                }
                if (null !== $method->returnType) {
                    $types[] = $method->returnType;
                }
            }
            foreach ([...$classDoc->getPropertyTagValues(), ...$classDoc->getPropertyReadTagValues(), ...$classDoc->getPropertyWriteTagValues()] as $property) {
                $types[] = $property->type;
            }
            $references = [...$references, ...$this->docReferences($file, $class, $types, $templates)];
        }

        foreach (ClassLike::members($file, $class) as $member) {
            $doc = NodeKind::Method === $member->kind || NodeKind::Property === $member->kind ? $this->doc($file, $member) : null;
            if (null === $doc) {
                continue;
            }
            $ignored = [...$this->docTypes->ignoredNames($doc), ...$templates];
            $tags = NodeKind::Method === $member->kind
                ? [...$doc->getParamTagValues(), ...$doc->getReturnTagValues(), ...$doc->getThrowsTagValues()]
                : $doc->getVarTagValues();
            $references = [...$references, ...$this->docReferences($file, $member, array_values(array_map(static fn (object $tag): TypeNode => $tag->type, $tags)), $ignored)];
        }

        // A `@var` on an assignment statement.
        foreach ($file->getDescendants($class, NodeKind::ExpressionStatement) as $statement) {
            $expression = $file->getChildren($statement)[0] ?? null;
            $assignment = NodeKind::Expression === $expression?->kind ? ($file->getChildren($expression)[0] ?? null) : $expression;
            if (NodeKind::Assignment !== $assignment?->kind || $this->outside($file, $statement, $class)) {
                continue;
            }
            $doc = $this->doc($file, $statement);
            if (null !== $doc) {
                $references = [...$references, ...$this->docReferences($file, $statement, array_values(array_map(static fn (object $tag): TypeNode => $tag->type, $doc->getVarTagValues())), [...$this->docTypes->ignoredNames($doc), ...$templates])];
            }
        }

        return $references;
    }

    /**
     * @param list<TypeNode> $types
     * @param list<string>   $ignored
     *
     * @return list<array{string, string, Span}>
     */
    private function docReferences(SourceFile $file, Node $node, array $types, array $ignored): array
    {
        $context = $this->context($file, Nodes::namespaceAt($file, $node->span->start));
        $references = [];
        foreach ($types as $type) {
            foreach ($this->docTypes->classes($type, $context, $ignored) as $name) {
                $references[] = [$name, 'doc', $node->span];
            }
        }

        return $references;
    }

    private function doc(SourceFile $file, Node $node): ?PhpDocNode
    {
        $comment = Nodes::docComment($file, $node);

        return '' === $comment ? null : $this->docTypes->parse($comment);
    }

    private function context(SourceFile $file, string $namespace): Context
    {
        $this->contexts ??= new \WeakMap();
        $contexts = $this->contexts[$file] ?? [];
        if (!isset($contexts[$namespace])) {
            $contexts[$namespace] = (new ContextFactory())->createForNamespace($namespace, $file->contents);
            $this->contexts[$file] = $contexts;
        }

        return $contexts[$namespace];
    }

    /** Inside a nested class-like, whose references are its own, or a closure's body of another class. */
    private function outside(SourceFile $file, Node $node, Node $class): bool
    {
        foreach ($file->getAncestors($node) as $ancestor) {
            if ($ancestor->id === $class->id) {
                return false;
            }
            if (\in_array($ancestor->kind, [...ClassLike::KINDS, NodeKind::AnonymousClass], true)) {
                return true;
            }
        }

        return true;
    }

    /** Not the name of a called function, of a constant, of the class itself or of a namespace. */
    private function isClassReference(SourceFile $file, Node $identifier): bool
    {
        $parent = $file->getParent($identifier);
        if (null === $parent || \in_array($parent->kind, [NodeKind::ConstantAccess, NodeKind::Namespace_], true)) {
            return false;
        }

        $holder = NodeKind::Expression === $parent->kind ? $file->getParent($parent) : null;

        return null === $holder || !\in_array($holder->kind, [NodeKind::FunctionCall, NodeKind::FunctionPartialApplication], true) || ($file->getChildren($holder)[0] ?? null)?->id !== $parent->id;
    }

    /** The catch clause whose types name the class. */
    private function catchClause(SourceFile $file, Node $identifier, Node $class): ?Node
    {
        $below = $identifier;
        foreach ($file->getAncestors($identifier) as $ancestor) {
            if ($ancestor->id === $class->id || NodeKind::Block === $ancestor->kind) {
                return null;
            }
            if (NodeKind::TryCatchClause === $ancestor->kind) {
                return NodeKind::Block === $below->kind ? null : $ancestor;
            }
            $below = $ancestor;
        }

        return null;
    }

    private function isInstanceof(SourceFile $file, Node $identifier): bool
    {
        $parent = $file->getParent($identifier);
        $binary = NodeKind::Expression === $parent?->kind ? $file->getParent($parent) : $parent;
        if (NodeKind::Binary !== $binary?->kind) {
            return false;
        }
        foreach ($file->getChildren($binary) as $child) {
            if (NodeKind::BinaryOperator === $child->kind) {
                return 'instanceof' === strtolower($file->getText($child));
            }
        }

        return false;
    }

    private function fullName(SourceFile $file, Node $class): string
    {
        $namespace = Nodes::namespaceAt($file, $class->span->start);

        return ('' === $namespace ? '' : $namespace.'\\').ClassLike::name($file, $class);
    }

    private static function kind(Node $class): string
    {
        return match ($class->kind) {
            NodeKind::Interface => Symbol::INTERFACE,
            NodeKind::Trait => Symbol::TRAIT,
            NodeKind::Enum => Symbol::ENUM,
            default => Symbol::CLASS_,
        };
    }

    private static function metadataKind(ClassLikeKind $kind): string
    {
        return match ($kind) {
            ClassLikeKind::Interface => Symbol::INTERFACE,
            ClassLikeKind::Trait => Symbol::TRAIT,
            ClassLikeKind::Enum => Symbol::ENUM,
            ClassLikeKind::Class_ => Symbol::CLASS_,
        };
    }
}
