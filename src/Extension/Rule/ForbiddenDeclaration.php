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
use MagoMigrate\Extension\PhpInsightsExtension;
use MagoMigrate\Extension\Scope;

/**
 * PHP Insights' Forbidden* checks: classes neither final nor abstract, final classes, traits,
 * private methods, functions and setters.
 */
final class ForbiddenDeclaration implements Rule
{
    /**
     * @param string       $insight one of {@see PhpInsightsExtension::CODES}
     * @param list<string> $allowed regular expressions of the setters to leave alone
     */
    public function __construct(
        private readonly string $insight,
        private readonly array $allowed = [],
    ) {
        foreach ($allowed as $pattern) {
            ClassLike::assertPattern($insight, $pattern);
        }
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(PhpInsightsExtension::CODES[$this->insight], 'PHP Insights '.$this->insight, 'Reports the declarations PHP Insights forbids.', Level::Error, true, match ($this->insight) {
            'ForbiddenDefineFunctions' => [NodeKind::Function],
            'ForbiddenPrivateMethods' => [NodeKind::Method],
            'ForbiddenSetterSniff' => [NodeKind::Method, NodeKind::Function],
            'ForbiddenTraits' => [NodeKind::Trait],
            default => [NodeKind::Class_],
        });
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $node = $context->node;
        $name = Scope::name($file, $node);
        $message = match ($this->insight) {
            'ForbiddenDefineFunctions' => $this->isInClass($file, $node) ? null : 'The function %s() is a global helper: these are forbidden.',
            'ForbiddenFinalClasses' => $this->has($file, $node, 'final') ? 'The class %s is final: these are forbidden.' : null,
            'ForbiddenNormalClasses' => $this->has($file, $node, 'final', 'abstract') ? null : 'The class %s must be final or abstract.',
            'ForbiddenPrivateMethods' => $this->has($file, $node, 'private') ? 'The method %s() is private: these are forbidden.' : null,
            'ForbiddenSetterSniff' => $this->isSetter($name) ? 'The setter %s() is forbidden: use the constructor, or name the behaviour.' : null,
            'ForbiddenTraits' => 'The trait %s is forbidden.',
            default => throw new \LogicException(\sprintf('No extension rule for PHP Insights\' %s.', $this->insight)),
        };
        if (null !== $message) {
            $context->report(Issue::new(\sprintf($message, $name), $node->span));
        }
    }

    private function isSetter(string $name): bool
    {
        // PHPUnit's setUp() is no setter.
        if ('setUp' === $name || 1 !== preg_match('/^set[A-Z0-9]/', $name)) {
            return false;
        }
        foreach ($this->allowed as $pattern) {
            if (1 === preg_match($pattern, $name)) {
                return false;
            }
        }

        return true;
    }

    /** A function declared inside a method; the rule gets the node without its ancestors, the file's index has them. */
    private function isInClass(SourceFile $file, Node $function): bool
    {
        foreach (Nodes::of($file, NodeKind::Function) as $indexed) {
            if ($indexed->id === $function->id) {
                foreach ($file->getAncestors($indexed) as $ancestor) {
                    if (\in_array($ancestor->kind, ClassLike::KINDS, true)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function has(SourceFile $file, Node $node, string ...$modifiers): bool
    {
        foreach ($file->getChildren($node) as $child) {
            if (NodeKind::Modifier === $child->kind && \in_array(strtolower($file->getText($child)), $modifiers, true)) {
                return true;
            }
        }

        return false;
    }
}
