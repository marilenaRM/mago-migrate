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
use MagoMigrate\Extension\Nodes;

/**
 * PHPMD's variable name rules: properties, parameters and local variables.
 *
 * As in PHPMD, only the first occurrence of a name in a method or function decides, parameters
 * first. Inside a member access or call (`$a->b($x)`) a name is allowed, and so are, for some
 * rules, a catch clause, a for-loop initialisation and a foreach operand; then the name is never
 * reported in that scope.
 */
abstract class VariableName implements Rule
{
    private const array MEMBER_ACCESSES = [
        NodeKind::MethodCall, NodeKind::NullSafeMethodCall, NodeKind::StaticMethodCall,
        NodeKind::PropertyAccess, NodeKind::NullSafePropertyAccess, NodeKind::StaticPropertyAccess,
        NodeKind::ClassConstantAccess, NodeKind::MethodPartialApplication, NodeKind::StaticMethodPartialApplication,
    ];

    /** Nodes between a foreach and its operand variables that PHPMD does not have. */
    private const array FOREACH_WRAPPERS = [
        NodeKind::Expression, NodeKind::Variable, NodeKind::ForeachTarget, NodeKind::ForeachKeyValueTarget, NodeKind::ForeachValueTarget,
    ];

    /** The file whose candidate names are cached: Mago calls the rule once per scope of it. */
    private ?SourceFile $file = null;

    /** @var list<Node> */
    private array $candidates = [];

    /** Whether the name breaks the rule, before its context is looked at. */
    abstract protected function breaks(string $name): bool;

    abstract protected function message(string $name): string;

    /** ShortVariable allows a name in a catch clause, a for-loop initialisation and a foreach operand. */
    abstract protected function allowsLoopsAndCatches(): bool;

    abstract protected function code(): string;

    /** The PHPMD rule's name. */
    abstract protected function rule(): string;

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition($this->code(), 'PHPMD '.$this->rule(), 'Reports what PHPMD '.$this->rule().' reports.', Level::Error, true, [NodeKind::Method, NodeKind::Function, NodeKind::Property]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $scope = $context->node;
        if (NodeKind::Method === $scope->kind && Nodes::inAnonymousClass($file, $scope)) {
            return;
        }

        $seen = [];
        foreach ($this->candidates($file, $scope) as $variable) {
            $name = substr($file->getText($variable), 1);
            $allowed = NodeKind::Property !== $scope->kind ? $this->allowance($file, $variable, $scope) : false;
            if (null === $allowed || isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;
            // An anonymous class's property counts in the method around it, but is reported as a property.
            if (!$allowed && (NodeKind::Property === $scope->kind || !$this->isProperty($file, $variable, $scope))) {
                $context->report(Issue::new($this->message($name), $variable->span));
            }
        }
    }

    /**
     * The names breaking the rule in the scope, parameters first. Only these need their context:
     * walking every node of every method in PHP costs more than the whole Mago lint.
     *
     * @return list<Node>
     */
    private function candidates(SourceFile $file, Node $scope): array
    {
        if ($this->file !== $file) {
            $this->file = $file;
            $this->candidates = array_values(array_filter($file->getNodes(NodeKind::DirectVariable), fn (Node $variable): bool => $this->breaks(substr($file->getText($variable), 1))));
        }

        $parameters = [];
        $variables = [];
        foreach ($this->candidates as $variable) {
            if ($scope->span->contains($variable->span)) {
                if (NodeKind::FunctionLikeParameter === $file->getParent($variable)?->kind) {
                    $parameters[] = $variable;
                } else {
                    $variables[] = $variable;
                }
            }
        }

        return [...$parameters, ...$variables];
    }

    private function isProperty(SourceFile $file, Node $variable, Node $scope): bool
    {
        foreach ($file->getAncestors($variable) as $ancestor) {
            if ($ancestor->id === $scope->id || NodeKind::Method === $ancestor->kind) {
                return false;
            }

            if (NodeKind::Property === $ancestor->kind) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return bool|null whether PHPMD allows a short name there; null when a nested function or named
     *                   class has it (an anonymous class and its methods belong to the method around them)
     */
    private function allowance(SourceFile $file, Node $variable, Node $scope): ?bool
    {
        $allowed = false;
        $operand = true;
        $child = $variable;
        if (!Nodes::belongsTo($file, $variable, $scope)) {
            return null;
        }

        foreach ($file->getAncestors($variable) as $ancestor) {
            if ($ancestor->id === $scope->id) {
                return $allowed;
            }

            if (\in_array($ancestor->kind, self::MEMBER_ACCESSES, true)) {
                $allowed = true;
            }

            if (!$this->allowsLoopsAndCatches()) {
                $child = $ancestor;

                continue;
            }

            if ((NodeKind::Foreach === $ancestor->kind && $operand) || NodeKind::TryCatchClause === $ancestor->kind) {
                $allowed = true;
            }

            $operand = $operand && \in_array($ancestor->kind, self::FOREACH_WRAPPERS, true);
            if (NodeKind::For === $ancestor->kind && 0 === Nodes::forSection($file, $ancestor, $child)) {
                $allowed = true;
            }

            $child = $ancestor;
        }

        return $allowed;
    }
}
