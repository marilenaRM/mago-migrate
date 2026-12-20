<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Analyzer;

use Mago\Sdk\Analyzer\AfterFileAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use MagoMigrate\Extension\ClassLike;
use MagoMigrate\Extension\Nodes;

/**
 * PHPMD's CouplingBetweenObjects, as PDepend counts it: the distinct classes and interfaces a class's
 * methods and properties name (types, `new`, static calls, `catch`, `instanceof`, `@throws`, and
 * `@return` without a native return class), leaving out the class's own ancestors and descendants.
 *
 * The ancestors and descendants are those PDepend knows: see {@see Hierarchy}.
 */
final class CouplingBetweenObjects implements ClassRule
{
    public const string CODE = 'phpmd-coupling-between-objects';

    private const string VAR_TYPE = '(\*\s*@var\s+(array\(\s*(\w+\s*=>\s*)?([a-zA-Z_\x7f-\xff\\\\][a-zA-Z0-9_\x7f-\xff\|\\\\]*)\s*\)|([a-zA-Z_\x7f-\xff\\\\][a-zA-Z0-9_\x7f-\xff\|\\\\]*))\s+|([a-zA-Z_\x7f-\xff\\\\][a-zA-Z0-9_\x7f-\xff\|\\\\]*)\[\]\s+|(array)\(\s*\)\s+)ix';

    /** What PDepend's `Type::isScalarType()` accepts: names, then their metaphone and soundex keys. */
    private const array SCALARS = ['array', 'bool', 'boolean', 'double', 'float', 'int', 'integer', 'mixed', 'real', 'resource', 'object', 'string', 'stdclass', 'void', 'null', 'false', 'true', 'unknown', 'unknown_type', 'AR', 'BL', 'BLN', 'TBL', 'FLT', 'INT', 'INTJR', 'MKST', 'OBJKT', 'RL', 'RSRS', 'STRNK', 'STTKLS', 'UNKNN', 'UNKNNTP', 'A600', 'B450', 'B400', 'D140', 'F430', 'I530', 'I532', 'M230', 'R400', 'R262', 'O122', 'S365', 'S324', 'U525'];

    /** @var \WeakMap<SourceFile, array<string, array<string, string>>> class imports, by file: requests run interleaved */
    private \WeakMap $aliases;

    public function __construct(
        private readonly int $maximum = 13,
    ) {
        $this->aliases = new \WeakMap();
    }

    public function code(): string
    {
        return self::CODE;
    }

    public function check(AfterFileAnalysisContext $context, SourceFile $file, Node $class, string $name, Hierarchy $hierarchy): void
    {
        $keys = array_values(array_unique(array_map(static fn (string $reference): string => strtolower(ltrim($reference, '\\')), $this->references($file, $class, $hierarchy))));
        $hierarchy->know($keys);
        $coupled = 0;
        foreach ($keys as $key) {
            if ($key !== $name && !$hierarchy->related($name, $key)) {
                ++$coupled;
            }
        }

        if ($coupled >= $this->maximum) {
            $context->report(Level::Error, self::CODE, Issue::new(\sprintf('The class %s has a coupling between objects value of %d. Consider to reduce the number of dependencies under %d.', ClassLike::name($file, $class), $coupled, $this->maximum), $class->span));
        }
    }

    /**
     * @return list<string> the class names the class's methods and properties refer to
     */
    private function references(SourceFile $file, Node $class, Hierarchy $hierarchy): array
    {
        $references = [];
        foreach (ClassLike::members($file, $class) as $member) {
            if (NodeKind::Method === $member->kind) {
                $references = [...$references, ...$this->classNames($file, $member), ...$this->docReferences($file, $member, $hierarchy)];
            } elseif (NodeKind::Property === $member->kind) {
                $references = [...$references, ...$this->propertyType($file, $member, $hierarchy)];
            }
        }

        return $references;
    }

    /**
     * @return list<string> the classes a node names in code
     */
    private function classNames(SourceFile $file, Node $node): array
    {
        $names = [];
        foreach ($file->getDescendants($node, NodeKind::Identifier) as $identifier) {
            if ($this->isClassReference($file, $identifier) && !$this->inside($file, $identifier, $node, NodeKind::AttributeList)) {
                $resolved = $file->getResolvedName($identifier);
                $names[] = $resolved->name ?? $file->getText($identifier);
            }
        }

        // PDepend reads the `mixed` and `object` types as classes of the current namespace.
        foreach ($file->getDescendants($node, NodeKind::Hint) as $hint) {
            $only = $file->getChildren($hint);
            if (1 === \count($only) && NodeKind::LocalIdentifier === $only[0]->kind && \in_array(strtolower($file->getText($only[0])), ['mixed', 'object'], true) && !$this->inside($file, $hint, $node, NodeKind::AttributeList)) {
                $names[] = Nodes::namespaceAt($file, $hint->span->start).'\\'.strtolower($file->getText($only[0]));
            }
        }

        return $names;
    }

    /** Not the name of a called function or of a constant. */
    private function isClassReference(SourceFile $file, Node $identifier): bool
    {
        $parent = $file->getParent($identifier);
        if (null === $parent || NodeKind::ConstantAccess === $parent->kind) {
            return false;
        }

        $holder = NodeKind::Expression === $parent->kind ? $file->getParent($parent) : null;

        return null === $holder || !\in_array($holder->kind, [NodeKind::FunctionCall, NodeKind::FunctionPartialApplication], true) || ($file->getChildren($holder)[0] ?? null)?->id !== $parent->id;
    }

    /** Whether a node of that kind holds the node, below the scope. */
    private function inside(SourceFile $file, Node $node, Node $scope, NodeKind $kind): bool
    {
        foreach ($file->getAncestors($node) as $ancestor) {
            if ($ancestor->id === $scope->id) {
                return false;
            }

            if ($kind === $ancestor->kind) {
                return true;
            }
        }

        return false;
    }

    /**
     * PDepend reads `@throws` types, and the first non-scalar `@return` type when the method has no
     * native return class.
     *
     * @return list<string>
     */
    private function docReferences(SourceFile $file, Node $method, Hierarchy $hierarchy): array
    {
        $comment = Nodes::docComment($file, $method);
        if ('' === $comment) {
            return [];
        }

        $names = [];
        if (preg_match_all('(\*\s*@throws\s+([a-zA-Z_\x7f-\xff\\\\][a-zA-Z0-9_\x7f-\xff\\\\]*))ix', $comment, $matches) > 0) {
            foreach ($matches[1] as $image) {
                $names[] = $this->lookup($file, $method->span->start, $image, $hierarchy);
            }
        }

        if (!$this->hasReturnClass($file, $method) && 1 === preg_match('(\*\s*@return\s+(array\(\s*(\w+\s*=>\s*)?([a-zA-Z_\x7f-\xff\\\\][a-zA-Z0-9_\x7f-\xff\|\\\\]*)\s*\)|([a-zA-Z_\x7f-\xff\\\\][a-zA-Z0-9_\x7f-\xff\|\\\\]*))\s+|([a-zA-Z_\x7f-\xff\\\\][a-zA-Z0-9_\x7f-\xff\|\\\\]*)\[\])ix', $comment, $match)) {
            foreach (explode('|', (string) end($match)) as $image) {
                $image = $this->lookup($file, $method->span->start, $image, $hierarchy);
                if (!self::isScalar($image)) {
                    $names[] = $image;

                    break;
                }
            }
        }

        return $names;
    }

    /** A native return type naming a single class, nullable or not, `self` and `static` included. */
    private function hasReturnClass(SourceFile $file, Node $method): bool
    {
        foreach ($file->getChildren($method) as $child) {
            if (NodeKind::FunctionLikeReturnTypeHint === $child->kind) {
                $hint = $file->getChildren($child)[0] ?? null;
                $type = null === $hint ? null : $file->getChildren($hint)[0] ?? null;
                if (NodeKind::NullableHint === $type?->kind) {
                    $hint = $file->getFirstDescendant($type, NodeKind::Hint);
                    $type = null === $hint ? null : $file->getChildren($hint)[0] ?? null;
                }

                return null !== $hint && \in_array($type?->kind, [NodeKind::Identifier, NodeKind::Keyword], true) && !self::isScalar($file->getText($hint));
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function propertyType(SourceFile $file, Node $property, Hierarchy $hierarchy): array
    {
        // The declared type: not the default value, nor an attribute.
        foreach ($file->getDescendants($property, NodeKind::Hint) as $hint) {
            if (!$this->inside($file, $hint, $property, NodeKind::Expression)) {
                return $this->classNames($file, $hint);
            }
        }

        // An untyped property: the first class of its `@var` annotation.
        if (1 === preg_match(self::VAR_TYPE, Nodes::docComment($file, $property), $match)) {
            foreach (explode('|', (string) end($match)) as $image) {
                $image = $this->lookup($file, $property->span->start, trim($image), $hierarchy);
                if (!self::isScalar($image)) {
                    return [$image];
                }
            }
        }

        return [];
    }

    /**
     * A docblock name as PDepend's use table resolves it: an imported alias, the name itself otherwise.
     * PDepend does not prefix the namespace: an unqualified name is a type of its own.
     */
    private function lookup(SourceFile $file, int $at, string $image, Hierarchy $hierarchy): string
    {
        $image = $this->aliases($file)[Nodes::namespaceAt($file, $at)][strtolower($image)] ?? $image;
        if (str_contains($image, '\\')) {
            return $image;
        }

        return $hierarchy->firstNamed($image) ?? $image;
    }

    /**
     * PDepend's use table holds the imports of the current namespace only.
     *
     * @return array<string, array<string, string>> the class imports of the file, by namespace and lowercase alias
     */
    private function aliases(SourceFile $file): array
    {
        if (isset($this->aliases[$file])) {
            return $this->aliases[$file];
        }

        $aliases = [];
        foreach ($file->getNodes(NodeKind::Use) as $use) {
            if ([] !== array_filter($file->getChildren($use), static fn (Node $child): bool => NodeKind::UseType === $child->kind)) {
                continue;
            }

            foreach ($file->getDescendants($use, NodeKind::UseItem) as $item) {
                $name = null;
                $alias = null;
                foreach ($file->getChildren($item) as $child) {
                    if (NodeKind::Identifier === $child->kind) {
                        $name = $file->getResolvedName($child)->name ?? $file->getText($child);
                    } elseif (NodeKind::UseItemAlias === $child->kind) {
                        $alias = $file->getText($file->getFirstDescendant($child, NodeKind::LocalIdentifier) ?? $child);
                    }
                }
                if (null !== $name) {
                    $name = ltrim($name, '\\');
                    $aliases[Nodes::namespaceAt($file, $use->span->start)][strtolower($alias ?? (false === ($at = strrpos($name, '\\')) ? $name : substr($name, $at + 1)))] = $name;
                }
            }
        }

        return $this->aliases[$file] = $aliases;
    }

    private static function isScalar(string $image): bool
    {
        $image = strtolower($image);

        return \in_array($image, self::SCALARS, true) || \in_array(metaphone($image), self::SCALARS, true) || \in_array(soundex(metaphone($image)), self::SCALARS, true);
    }
}
