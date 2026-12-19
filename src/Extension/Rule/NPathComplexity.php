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
use MagoMigrate\Extension\Scope;

/**
 * PHPMD's NPathComplexity, computed as PDepend computes it, quirks included.
 *
 * PDepend walks statements with a running path count: if, elseif, while, do, for, foreach, switch,
 * try, return and the ternary operator multiply it, every other node passes it through, closures
 * included. A condition adds one per `&&`, `||`, `and`, `or` and `xor`, and a ternary in it adds its
 * own count. PDepend reads a ternary's condition as the first operand of the flat expression that
 * holds it, so the condition of `$a && $b ? 1 : 2` counts nothing in the ternary itself, while that
 * of `($a && $b) ? 1 : 2` does. Counts are decimal strings, added and multiplied as PDepend does.
 */
final class NPathComplexity implements Rule
{
    public const string CODE = 'phpmd-npath-complexity';

    private const array BOOLEAN_OPERATORS = ['&&', '||', 'and', 'or', 'xor'];

    private SourceFile $file;

    public function __construct(
        private readonly int $minimum = 200,
    ) {
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD NPathComplexity', 'Reports methods and functions with too many acyclic execution paths.', Level::Error, true, [NodeKind::Class_, NodeKind::Trait, NodeKind::Enum, NodeKind::Function]);
    }

    /**
     * PHPMD checks functions and the methods of classes, traits and enums, not those of an interface
     * or an anonymous class: a method is read from its class, as Mago sends a rule no ancestors.
     */
    public function lint(LintContext $context): void
    {
        $this->file = $context->file;
        $node = $context->node;
        $callables = NodeKind::Function === $node->kind ? [$node] : array_filter(ClassLike::members($this->file, $node), static fn (Node $member): bool => NodeKind::Method === $member->kind);
        foreach ($callables as $callable) {
            $npath = $this->npath($callable);
            if ($npath >= $this->minimum) {
                $context->report(Issue::new(\sprintf('The %s %s() has an NPath complexity of %s. The configured NPath complexity threshold is %d.', Scope::kind($callable), Scope::name($this->file, $callable), $npath, $this->minimum), $callable->span));
            }
        }
    }

    private function npath(Node $callable): string
    {
        foreach ($this->file->getChildren($callable) as $child) {
            if (\in_array($child->kind, [NodeKind::Block, NodeKind::MethodBody], true)) {
                return $this->paths($child);
            }
        }

        return '1';
    }

    /** The factor a node multiplies the running path count by. */
    private function paths(Node $node): string
    {
        return match ($node->kind) {
            NodeKind::If => $this->ifPaths($node),
            NodeKind::While => self::add(self::add($this->sum($this->firstExpression($node)), $this->product($this->childrenOf($node, NodeKind::WhileBody))), '1'),
            NodeKind::DoWhile => self::add(self::add($this->product($this->childrenOf($node, NodeKind::Statement)), $this->sum($this->firstExpression($node))), '1'),
            NodeKind::For => $this->forPaths($node),
            NodeKind::Foreach => self::add(self::add($this->sum($this->firstExpression($node)), '1'), $this->product($this->childrenOf($node, NodeKind::ForeachBody))),
            NodeKind::Switch => $this->switchPaths($node),
            NodeKind::Try => $this->tryPaths($node),
            NodeKind::Return => '0' === ($sum = $this->sum($this->firstExpression($node))) ? '1' : $sum,
            NodeKind::Conditional => self::mul($this->paths($this->conditionalParts($node)[0]), $this->ternary($node)),
            // PDepend does not walk into an anonymous class (its methods count neither here nor on their own),
            // a nested function (counted on its own), nor constant expressions: default values, `static`
            // initialisers and attributes.
            NodeKind::AnonymousClass, NodeKind::Function, NodeKind::FunctionLikeParameterList, NodeKind::Static, NodeKind::AttributeList => '1',
            default => $this->product($this->file->getChildren($node)),
        };
    }

    /**
     * @param list<Node> $nodes
     */
    private function product(array $nodes): string
    {
        $npath = '1';
        foreach ($nodes as $node) {
            $npath = self::mul($npath, $this->paths($node));
        }

        return $npath;
    }

    /** What a node adds when PDepend sums a condition. */
    private function sum(?Node $node): string
    {
        if (null === $node) {
            return '0';
        }

        if (NodeKind::Conditional === $node->kind) {
            return self::add($this->sum($this->conditionalParts($node)[0]), $this->ternary($node));
        }

        $sum = '0';
        if (NodeKind::Binary === $node->kind && $this->isBoolean($node)) {
            $sum = '1';
        }
        foreach ($this->file->getChildren($node) as $child) {
            $sum = self::add($sum, $this->sum($child));
        }

        return $sum;
    }

    private function ternary(Node $node): string
    {
        [, $then, $else] = $this->conditionalParts($node);
        $npath = $this->sum($this->firstOperand($node));
        if (null === $then) {
            $npath = self::mul($npath, '2');
        }

        return self::add(self::add(self::add($npath, $this->sum($then)), $this->sum($else)), '2');
    }

    /**
     * @return array{Node, ?Node, ?Node} the condition, the `then` part (none for `?:`) and the `else` part
     */
    private function conditionalParts(Node $node): array
    {
        $parts = $this->childrenOf($node, NodeKind::Expression);

        return 2 === \count($parts) ? [$parts[0], null, $parts[1]] : [$parts[0], $parts[1] ?? null, $parts[2] ?? null];
    }

    /**
     * PDepend's ternary condition: the first operand of the flat expression holding the ternary, which
     * spans every binary operator around it up to a parenthesis.
     */
    private function firstOperand(Node $conditional): Node
    {
        $root = $conditional;
        for ($parent = $this->file->getParent($root); null !== $parent && NodeKind::Expression === $parent->kind; $parent = $this->file->getParent($root)) {
            $holder = $this->file->getParent($parent);
            if (null === $holder || !\in_array($holder->kind, [NodeKind::Binary, NodeKind::Conditional], true) || ($this->file->getChildren($holder)[0] ?? null)?->id !== $parent->id) {
                break;
            }
            $root = $holder;
        }

        $operand = $root;
        while (\in_array($operand->kind, [NodeKind::Binary, NodeKind::Conditional, NodeKind::Expression], true) && null !== $first = $this->file->getChildren($operand)[0] ?? null) {
            $operand = $first;
        }

        return $operand;
    }

    private function ifPaths(Node $if): string
    {
        $npath = $this->sum($this->firstExpression($if));
        $body = $this->file->getChildren($this->childrenOf($if, NodeKind::IfBody)[0] ?? $if)[0] ?? null;
        if (null === $body) {
            return self::add($npath, '1');
        }

        $else = false;
        $then = [];
        foreach ($this->file->getChildren($body) as $part) {
            switch ($part->kind) {
                case NodeKind::Statement:
                    // `if (): ... endif;` holds its statements directly: together they form one branch.
                    $then[] = $part;
                    break;
                case NodeKind::IfStatementBodyElseIfClause:
                case NodeKind::IfColonDelimitedBodyElseIfClause:
                    $npath = self::add(self::add($npath, $this->sum($this->firstExpression($part))), $this->product($this->childrenOf($part, NodeKind::Statement)));
                    break;
                case NodeKind::IfStatementBodyElseClause:
                case NodeKind::IfColonDelimitedBodyElseClause:
                    $npath = self::add($npath, $this->product($this->childrenOf($part, NodeKind::Statement)));
                    $else = true;
                    break;
            }
        }
        $npath = self::add($npath, $this->product($then));

        return $else ? $npath : self::add($npath, '1');
    }

    private function forPaths(Node $for): string
    {
        $npath = '1';
        foreach ($this->file->getChildren($for) as $child) {
            if (NodeKind::Expression === $child->kind && 1 === Nodes::forSection($this->file, $for, $child)) {
                $npath = self::add($npath, $this->sum($child));
            } elseif (NodeKind::ForBody === $child->kind) {
                $npath = self::add($npath, $this->paths($child));
            }
        }

        return $npath;
    }

    private function switchPaths(Node $switch): string
    {
        $npath = $this->sum($this->firstExpression($switch));
        $body = $this->file->getChildren($this->childrenOf($switch, NodeKind::SwitchBody)[0] ?? $switch)[0] ?? null;
        foreach (null === $body ? [] : $this->childrenOf($body, NodeKind::SwitchCase) as $case) {
            $npath = self::add($npath, $this->paths($case));
        }

        return $npath;
    }

    private function tryPaths(Node $try): string
    {
        $npath = '0';
        foreach ($this->file->getChildren($try) as $child) {
            if (\in_array($child->kind, [NodeKind::Block, NodeKind::TryCatchClause, NodeKind::TryFinallyClause], true)) {
                $npath = self::add($npath, $this->paths($child));
            }
        }

        return $npath;
    }

    private function isBoolean(Node $binary): bool
    {
        $operator = $this->childrenOf($binary, NodeKind::BinaryOperator)[0] ?? null;

        return null !== $operator && \in_array(strtolower($this->file->getText($operator)), self::BOOLEAN_OPERATORS, true);
    }

    private function firstExpression(Node $node): ?Node
    {
        return $this->childrenOf($node, NodeKind::Expression)[0] ?? null;
    }

    /**
     * @return list<Node>
     */
    private function childrenOf(Node $node, NodeKind $kind): array
    {
        return array_values(array_filter($this->file->getChildren($node), static fn (Node $child): bool => $kind === $child->kind));
    }

    /** PDepend's MathUtil: exact with bcmath, integers otherwise. `is_numeric()` only narrows the type for bcmath. */
    private static function add(string $left, string $right): string
    {
        return \function_exists('bcadd') && is_numeric($left) && is_numeric($right) ? bcadd($left, $right) : (string) ((int) $left + (int) $right);
    }

    private static function mul(string $left, string $right): string
    {
        return \function_exists('bcmul') && is_numeric($left) && is_numeric($right) ? bcmul($left, $right) : (string) ((int) $left * (int) $right);
    }
}
