<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Rule;

use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use MagoMigrate\Extension\ClassLike;
use MagoMigrate\Extension\Nodes;

/**
 * PHPMD's UnusedLocalVariable. It reads no data flow: in a method or function, with its closures
 * and anonymous classes, a name is unused when it appears once, or only on the left of `=` and the
 * compound assignments. Any other place counts as a use: `$a['k'] = 1`, `unset($a)`, `"${a}"`, a
 * `compact('a')` argument. A closure's `use ($a)` is not an occurrence at all.
 *
 * The first occurrence decides whether a name is allowed and is the one reported. A parameter, a
 * static variable, `"${a}"` and `compact('a')` always count as a use, so a name seen more than once
 * is only unused when every occurrence is a plain variable: the first is then the first in source.
 */
final readonly class UnusedLocalVariable implements Rule
{
    public const string CODE = 'phpmd-unused-local-variable';

    private const array SUPERGLOBALS = [
        '$argc', '$argv', '$_COOKIE', '$_ENV', '$_FILES', '$_GET', '$_POST', '$_REQUEST', '$_SERVER', '$_SESSION',
        '$GLOBALS', '$HTTP_RAW_POST_DATA', '$php_errormsg', '$http_response_header',
    ];

    /** Nodes around a variable that PDepend does not have. */
    private const array WRAPPERS = [NodeKind::Variable, NodeKind::Expression];

    /** What PDepend's foreach statement holds directly: its operand, key and value, not `&$value`. */
    private const array FOREACH_PARTS = [NodeKind::Foreach, NodeKind::ForeachKeyValueTarget, NodeKind::ForeachValueTarget];

    /**
     * @param list<string> $exceptions names without `$`
     */
    public function __construct(
        private bool $allowUnusedForeachVariables = false,
        private array $exceptions = [],
    ) {
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD UnusedLocalVariable', 'Reports what PHPMD UnusedLocalVariable reports.', Level::Error, true, [NodeKind::Method, NodeKind::Function]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $scope = $context->node;
        if (NodeKind::Method === $scope->kind && Nodes::inAnonymousClass($file, $scope)) {
            return;
        }

        // A nested function or named class is checked on its own; closures and anonymous classes are not.
        $elsewhere = Nodes::within($file, $scope, NodeKind::Function, ...ClassLike::KINDS);
        $belongs = static function (Node $node) use ($elsewhere): bool {
            foreach ($elsewhere as $other) {
                if ($other->span->contains($node->span)) {
                    return false;
                }
            }

            return true;
        };

        /** @var array<string, list<array{node: Node, used: bool, parent: NodeKind, image: string}>> $occurrences in source order */
        $occurrences = [];
        foreach (Nodes::within($file, $scope, NodeKind::DirectVariable) as $variable) {
            $name = $file->getText($variable);
            if ('$this' === $name || \in_array($name, self::SUPERGLOBALS, true) || !$belongs($variable)) {
                continue;
            }

            [$parent, $child] = self::parentOf($file, $variable);
            if (null === $parent || self::ignored($file, $parent, $child)) {
                continue;
            }

            $assigned = NodeKind::Assignment === $parent->kind && self::isFirstChild($file, $parent, $child);
            $occurrences[$name][] = [
                'node' => $variable,
                'used' => !$assigned,
                'parent' => $parent->kind,
                'image' => $name,
            ];
        }

        foreach (Nodes::within($file, $scope, NodeKind::IndirectVariable) as $variable) {
            $name = self::inStringName($file, $variable);
            if (null !== $name && $belongs($variable)) {
                $occurrences[$name][] = ['node' => $variable, 'used' => true, 'parent' => NodeKind::StringPart, 'image' => $name];
            }
        }

        foreach (Nodes::within($file, $scope, NodeKind::FunctionCall) as $call) {
            if (!$belongs($call) || !self::isCompact($file, $call)) {
                continue;
            }
            foreach (Nodes::within($file, $call, NodeKind::LiteralString, NodeKind::LiteralInteger, NodeKind::LiteralFloat) as $literal) {
                $image = $file->getText($literal);
                $occurrences['$'.trim($image, '\'"')][] = ['node' => $literal, 'used' => true, 'parent' => NodeKind::ArgumentList, 'image' => $image];
            }
        }

        foreach (self::parameterNames($file, $scope) as $name) {
            unset($occurrences[$name]);
        }

        foreach ($occurrences as $nodes) {
            if (\count($nodes) > 1 && [] !== array_filter($nodes, static fn (array $occurrence): bool => $occurrence['used'])) {
                continue;
            }

            $first = $nodes[0];
            if ($this->allowed($first['parent'], $first['image'])) {
                continue;
            }

            $context->report(Issue::new(\sprintf("Avoid unused local variables such as '%s'.", $first['image']), $first['node']->span));
        }
    }

    private function allowed(NodeKind $parent, string $image): bool
    {
        return NodeKind::TryCatchClause === $parent
            || NodeKind::FunctionLikeParameter === $parent
            || ($this->allowUnusedForeachVariables && \in_array($parent, self::FOREACH_PARTS, true))
            || \in_array(substr($image, 1), $this->exceptions, true);
    }

    /**
     * @return array{0: Node|null, 1: Node} the node PDepend would see as the variable's parent, and its child there
     */
    private static function parentOf(SourceFile $file, Node $variable): array
    {
        $child = $variable;
        $parent = $file->getParent($variable);
        while (null !== $parent && \in_array($parent->kind, self::WRAPPERS, true)) {
            $child = $parent;
            $parent = $file->getParent($parent);
        }

        return [$parent, $child];
    }

    /** A property, the property of `Foo::$bar`, a closure's `use ($a)`: no local variable for PHPMD. */
    private static function ignored(SourceFile $file, Node $parent, Node $child): bool
    {
        return match ($parent->kind) {
            NodeKind::PropertyConcreteItem, NodeKind::PropertyAbstractItem, NodeKind::ClosureUseClauseVariable => true,
            NodeKind::StaticPropertyAccess => !self::isFirstChild($file, $parent, $child) && !self::readAsVariable($file, $parent),
            default => false,
        };
    }

    /**
     * PDepend's parser reads a few static property accesses as a call named by a local variable:
     * `new Foo::$bar()`, `Foo::$bar->baz()[0]`, `Foo::$bar[0]()`. `Foo::$bar()` is one in Mago too.
     */
    private static function readAsVariable(SourceFile $file, Node $access): bool
    {
        [$parent, $child] = self::climb($file, $access);

        return match ($parent?->kind) {
            NodeKind::Instantiation => [] !== array_filter($file->getChildren($parent), static fn (Node $part): bool => NodeKind::ArgumentList === $part->kind),
            NodeKind::MethodCall, NodeKind::NullSafeMethodCall => self::isFirstChild($file, $parent, $child) && self::indexed($file, $parent),
            NodeKind::ArrayAccess => self::isFirstChild($file, $parent, $child) && self::called($file, $parent),
            default => false,
        };
    }

    private static function indexed(SourceFile $file, Node $node): bool
    {
        [$parent, $child] = self::climb($file, $node);

        return NodeKind::ArrayAccess === $parent?->kind && self::isFirstChild($file, $parent, $child);
    }

    private static function called(SourceFile $file, Node $node): bool
    {
        [$parent, $child] = self::climb($file, $node);

        return NodeKind::FunctionCall === $parent?->kind && self::isFirstChild($file, $parent, $child);
    }

    /**
     * @return array{0: Node|null, 1: Node} the first parent that is not a wrapper of an expression, and its child there
     */
    private static function climb(SourceFile $file, Node $node): array
    {
        $child = $node;
        $parent = $file->getParent($node);
        while (null !== $parent && \in_array($parent->kind, [NodeKind::Access, NodeKind::Call, NodeKind::Expression], true)) {
            $child = $parent;
            $parent = $file->getParent($parent);
        }

        return [$parent, $child];
    }

    private static function isFirstChild(SourceFile $file, Node $parent, Node $child): bool
    {
        return ($file->getChildren($parent)[0] ?? null)?->id === $child->id;
    }

    /** `"${a}"` names `$a`; outside a string `${a}` names the variable a constant holds. */
    private static function inStringName(SourceFile $file, Node $variable): ?string
    {
        $expression = $file->getChildren($variable)[0] ?? null;
        $identifier = null === $expression ? null : ($file->getChildren($expression)[0] ?? null);
        if (NodeKind::Identifier !== $identifier?->kind) {
            return null;
        }

        [$parent] = self::parentOf($file, $variable);

        return NodeKind::StringPart === $parent?->kind ? '$'.$file->getText($identifier) : null;
    }

    private static function isCompact(SourceFile $file, Node $call): bool
    {
        $function = $file->getChildren($call)[0] ?? null;
        if (null === $function) {
            return false;
        }
        $name = trim($file->getText($function), '\\');
        $slash = strrpos($name, '\\');

        return 0 === strcasecmp(false === $slash ? $name : substr($name, $slash + 1), 'compact');
    }

    /**
     * @return list<string> the scope's own parameters: those of its closures still count
     */
    private static function parameterNames(SourceFile $file, Node $scope): array
    {
        $names = [];
        foreach ($file->getChildren($scope) as $list) {
            if (NodeKind::FunctionLikeParameterList !== $list->kind) {
                continue;
            }
            foreach ($file->getChildren($list) as $parameter) {
                foreach ($file->getChildren($parameter) as $part) {
                    if (NodeKind::DirectVariable === $part->kind) {
                        $names[] = $file->getText($part);
                    }
                }
            }
        }

        return $names;
    }
}
