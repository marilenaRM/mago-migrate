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
 * PHPMD's CountInLoopExpression: `count()` or `sizeof()` in the condition of a for, while or do loop
 * of a class, trait or enum method. Like PHPMD, a for loop's initialisation and update, a foreach and
 * a fully qualified `\count()` in a namespace are left out.
 */
final class CountInLoopExpression implements Rule
{
    public const string CODE = 'phpmd-count-in-loop-expression';

    private const array FUNCTIONS = ['count', 'sizeof'];

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD CountInLoopExpression', 'Reports count() in a loop condition.', Level::Error, true, [NodeKind::Class_, NodeKind::Trait, NodeKind::Enum]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $class = $context->node;
        $namespace = $this->namespace($file, $class);
        foreach (Nodes::within($file, $class, NodeKind::For, NodeKind::While, NodeKind::DoWhile) as $loop) {
            if (!$this->inMethodOf($file, $loop, $class)) {
                continue;
            }

            $label = match ($loop->kind) {
                NodeKind::For => 'for',
                NodeKind::While => 'while',
                default => 'do',
            };
            foreach ($this->conditions($file, $loop) as $condition) {
                foreach ($file->getDescendants($condition, NodeKind::FunctionCall) as $call) {
                    $function = $this->functionName($file, $call, '' !== $namespace);
                    if (null !== $function) {
                        $context->report(Issue::new(\sprintf('Avoid using %s%s() function in %s loops.', '' === $namespace ? '' : $namespace.'\\', $function, $label), $loop->span));
                    }
                }
            }
        }
    }

    /**
     * PHPMD checks the loops in the class's own methods, closures and anonymous classes in them
     * included, not those of a nested function or named class.
     */
    private function inMethodOf(SourceFile $file, Node $loop, Node $class): bool
    {
        $method = false;
        foreach ($file->getAncestors($loop) as $ancestor) {
            if ($ancestor->id === $class->id) {
                return $method;
            }

            if (NodeKind::Function === $ancestor->kind || \in_array($ancestor->kind, ClassLike::KINDS, true)) {
                return false;
            }

            $method = $method || NodeKind::Method === $ancestor->kind;
        }

        return false;
    }

    /**
     * @return list<Node>
     */
    private function conditions(SourceFile $file, Node $loop): array
    {
        $expressions = array_values(array_filter($file->getChildren($loop), static fn (Node $child): bool => NodeKind::Expression === $child->kind));
        if (NodeKind::For !== $loop->kind) {
            return $expressions;
        }

        return array_values(array_filter($expressions, static fn (Node $expression): bool => 1 === Nodes::forSection($file, $loop, $expression)));
    }

    /** `count`, or `\count` outside a namespace, as PHPMD strips only the current namespace from the name. */
    private function functionName(SourceFile $file, Node $call, bool $namespaced): ?string
    {
        // The called name only, not a call in its arguments: `$g(count($items))` is not a count().
        $callee = $file->getChildren($call)[0] ?? null;
        $identifier = null === $callee ? null : ($file->getChildren($callee)[0] ?? null);
        $name = null === $identifier || NodeKind::Identifier !== $identifier->kind ? null : ($file->getChildren($identifier)[0] ?? null);
        if (null === $name || (NodeKind::LocalIdentifier !== $name->kind && ($namespaced || NodeKind::FullyQualifiedIdentifier !== $name->kind))) {
            return null;
        }

        $function = ltrim($file->getText($name), '\\');

        return \in_array($function, self::FUNCTIONS, true) ? $function : null;
    }

    /** Mago sends the class without its namespace: the last namespace declared before it. */
    private function namespace(SourceFile $file, Node $class): string
    {
        $before = substr($file->contents, 0, $class->span->start);
        if (0 === preg_match_all('/^\s*namespace\s+([\w\\\\]+)\s*[;{]/m', $before, $matches)) {
            return '';
        }

        return (string) end($matches[1]);
    }
}
