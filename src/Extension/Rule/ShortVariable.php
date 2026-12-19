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

/**
 * PHPMD's ShortVariable: properties, parameters and local variables shorter than the minimum.
 *
 * As in PHPMD, only the first occurrence of a name in a method or function decides, parameters
 * first. It is allowed inside a catch clause, a member access or call (`$a->b($x)`), a for-loop
 * initialisation, or as a foreach operand; then the name is never reported in that scope.
 */
final class ShortVariable implements Rule
{
    public const string CODE = 'phpmd-short-variable';

    private const array MEMBER_ACCESSES = [
        NodeKind::MethodCall, NodeKind::NullSafeMethodCall, NodeKind::StaticMethodCall,
        NodeKind::PropertyAccess, NodeKind::NullSafePropertyAccess, NodeKind::StaticPropertyAccess,
        NodeKind::ClassConstantAccess, NodeKind::MethodPartialApplication, NodeKind::StaticMethodPartialApplication,
    ];

    /** Nodes between a foreach and its operand variables that PHPMD does not have. */
    private const array FOREACH_WRAPPERS = [
        NodeKind::Expression, NodeKind::Variable, NodeKind::ForeachTarget, NodeKind::ForeachKeyValueTarget, NodeKind::ForeachValueTarget,
    ];

    /** The file whose short variables are cached: Mago calls the rule once per scope of it. */
    private ?SourceFile $file = null;

    /** @var list<Node> */
    private array $short = [];

    /**
     * @param list<string> $exceptions variable names, without `$`, allowed to be short
     */
    public function __construct(
        private readonly int $minimum = 3,
        private readonly array $exceptions = [],
    ) {
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD ShortVariable', 'Reports variables with names shorter than the minimum.', Level::Error, true, [NodeKind::Method, NodeKind::Function, NodeKind::Property]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $scope = $context->node;
        $seen = [];
        foreach ($this->shortVariables($file, $scope) as $variable) {
            $name = substr($file->getText($variable), 1);
            $allowed = NodeKind::Property !== $scope->kind ? $this->allowance($file, $variable, $scope) : false;
            if (null === $allowed || isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;
            if (!$allowed) {
                $context->report(Issue::new(\sprintf('Avoid variables with short names like $%s. Configured minimum length is %d.', $name, $this->minimum), $variable->span));
            }
        }
    }

    /**
     * The short names in the scope, parameters first. Only these need their context: walking
     * every node of every method in PHP costs more than the whole Mago lint.
     *
     * @return list<Node>
     */
    private function shortVariables(SourceFile $file, Node $scope): array
    {
        if ($this->file !== $file) {
            $this->file = $file;
            $this->short = array_values(array_filter($file->getNodes(NodeKind::DirectVariable), function (Node $variable) use ($file): bool {
                $name = substr($file->getText($variable), 1);

                return \strlen($name) < $this->minimum && !\in_array($name, $this->exceptions, true);
            }));
        }

        $parameters = [];
        $variables = [];
        foreach ($this->short as $variable) {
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

    /**
     * @return bool|null whether PHPMD allows a short name there; null when a nested method, function or class has it
     */
    private function allowance(SourceFile $file, Node $variable, Node $scope): ?bool
    {
        $allowed = false;
        $operand = true;
        $child = $variable;
        foreach ($file->getAncestors($variable) as $ancestor) {
            if ($ancestor->id === $scope->id) {
                return $allowed;
            }

            if (NodeKind::Method === $ancestor->kind || NodeKind::Function === $ancestor->kind || NodeKind::AnonymousClass === $ancestor->kind) {
                return null;
            }

            if (NodeKind::Foreach === $ancestor->kind && $operand) {
                $allowed = true;
            }

            $operand = $operand && \in_array($ancestor->kind, self::FOREACH_WRAPPERS, true);
            if (NodeKind::TryCatchClause === $ancestor->kind || \in_array($ancestor->kind, self::MEMBER_ACCESSES, true)) {
                $allowed = true;
            }

            // A for loop's initialisation is what its header holds before the first `;`.
            if (NodeKind::For === $ancestor->kind) {
                $semicolon = strpos($file->getText($ancestor), ';');
                $allowed = $allowed || (false !== $semicolon && $child->span->end <= $ancestor->span->start + $semicolon);
            }

            $child = $ancestor;
        }

        return $allowed;
    }
}
