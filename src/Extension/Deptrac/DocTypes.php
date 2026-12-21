<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Deptrac;

use phpDocumentor\Reflection\FqsenResolver;
use phpDocumentor\Reflection\Type;
use phpDocumentor\Reflection\TypeResolver;
use phpDocumentor\Reflection\Types\Compound;
use phpDocumentor\Reflection\Types\Context;
use phpDocumentor\Reflection\Types\Object_;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TemplateTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TypeAliasImportTagValueNode;
use PHPStan\PhpDocParser\Ast\PhpDoc\TypeAliasTagValueNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeItemNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayTypeNode;
use PHPStan\PhpDocParser\Ast\Type\CallableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\CallableTypeParameterNode;
use PHPStan\PhpDocParser\Ast\Type\ConstTypeNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IntersectionTypeNode;
use PHPStan\PhpDocParser\Ast\Type\NullableTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Ast\Type\UnionTypeNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;

/**
 * The classes a docblock names, as Deptrac reads them: with the same parsers, in the scope of
 * the namespace and its imports, template and alias names left out.
 */
final class DocTypes
{
    private readonly Lexer $lexer;

    private readonly PhpDocParser $parser;

    private readonly TypeResolver $resolver;

    public function __construct()
    {
        $config = new ParserConfig(usedAttributes: []);
        $constants = new ConstExprParser($config);
        $this->lexer = new Lexer($config);
        $this->parser = new PhpDocParser($config, new TypeParser($config, $constants), $constants);
        $this->resolver = new TypeResolver(new FqsenResolver());
    }

    public function parse(string $comment): PhpDocNode
    {
        return $this->parser->parse(new TokenIterator($this->lexer->tokenize($comment)));
    }

    /**
     * Deptrac merges these names with `+`, by index: an alias at an index a template takes is lost.
     *
     * @return list<string> the names the docblock introduces, which are no classes
     */
    public function ignoredNames(PhpDocNode $doc): array
    {
        $templates = array_map(static fn (TemplateTagValueNode $tag): string => $tag->name, $doc->getTemplateTagValues() + $doc->getTemplateTagValues('@template-covariant'));
        $aliases = array_map(static fn (TypeAliasTagValueNode $tag): string => $tag->alias, $doc->getTypeAliasTagValues());
        $imports = array_map(static fn (TypeAliasImportTagValueNode $tag): string => $tag->importedAs ?? $tag->importedAlias, $doc->getTypeAliasImportTagValues());

        return array_values($templates + $aliases + $imports);
    }

    /**
     * @param list<string> $ignored
     *
     * @return list<string> fully qualified class names, without their leading backslash
     */
    public function classes(TypeNode $type, Context $context, array $ignored): array
    {
        return match (true) {
            $type instanceof IdentifierTypeNode => \in_array($type->name, $ignored, true) ? [] : $this->resolve($type->name, $context),
            $type instanceof ConstTypeNode && $type->constExpr instanceof ConstFetchNode => $this->resolve($type->constExpr->className, $context),
            $type instanceof NullableTypeNode, $type instanceof ArrayTypeNode => $this->classes($type->type, $context, $ignored),
            $type instanceof UnionTypeNode, $type instanceof IntersectionTypeNode => $this->all($type->types, $context, $ignored),
            $type instanceof GenericTypeNode => $this->generic($type, $context, $ignored),
            $type instanceof ArrayShapeNode => $this->all(array_map(static fn (ArrayShapeItemNode $item): TypeNode => $item->valueType, $type->items), $context, $ignored),
            $type instanceof CallableTypeNode => [...$this->classes($type->returnType, $context, $ignored), ...$this->all(array_map(static fn (CallableTypeParameterNode $parameter): TypeNode => $parameter->type, $type->parameters), $context, $ignored)],
            default => $this->resolve((string) $type, $context),
        };
    }

    /**
     * @param list<string> $ignored
     *
     * @return list<string>
     */
    private function generic(GenericTypeNode $type, Context $context, array $ignored): array
    {
        // `int<0, max>` names no class; the `list` of `list<Foo>` is no class either.
        $name = (string) $type->type;
        if ('int' === $name) {
            return $this->classes($type->type, $context, $ignored);
        }
        $outer = \in_array($name, ['list', 'non-empty-list'], true) ? [] : $this->classes($type->type, $context, $ignored);

        return [...$outer, ...$this->all($type->genericTypes, $context, $ignored)];
    }

    /**
     * @param array<TypeNode> $types
     * @param list<string>    $ignored
     *
     * @return list<string>
     */
    private function all(array $types, Context $context, array $ignored): array
    {
        $classes = [];
        foreach ($types as $type) {
            $classes = [...$classes, ...$this->classes($type, $context, $ignored)];
        }

        return $classes;
    }

    /**
     * @return list<string>
     */
    private function resolve(string $type, Context $context): array
    {
        try {
            return self::objects($this->resolver->resolve($type, $context));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return list<string>
     */
    private static function objects(Type $type): array
    {
        if ($type instanceof Object_) {
            $fqsen = $type->getFqsen();

            return null === $fqsen ? [] : [ltrim((string) $fqsen, '\\')];
        }
        // Deptrac reads unions only: an intersection resolved whole names no class.
        if ($type instanceof Compound) {
            $classes = [];
            foreach ($type as $inner) {
                $classes = [...$classes, ...self::objects($inner)];
            }

            return $classes;
        }

        return [];
    }
}
