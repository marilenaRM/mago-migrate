<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Rule;

use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;
use MagoMigrate\Extension\Nodes;
use MagoMigrate\Extension\Scope;

/**
 * PHPMD's ExitExpression: `exit` and `die` inside a method or function.
 */
final class ExitExpression implements Rule
{
    public const string CODE = 'phpmd-exit-expression';

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD ExitExpression', 'Reports exit and die inside a method or function.', Level::Error, true, [NodeKind::Method, NodeKind::Function]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $scope = $context->node;
        if (Nodes::inAnonymousClass($file, $scope)) {
            return;
        }
        foreach (Nodes::within($file, $scope, NodeKind::ExitConstruct, NodeKind::DieConstruct) as $exit) {
            if (Nodes::belongsTo($file, $exit, $scope)) {
                $context->report(Issue::new(\sprintf('The %s %s() contains an exit expression.', Scope::kind($scope), Scope::name($file, $scope)), $exit->span));
            }
        }
    }
}
