<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Fixtures\Phpstan;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A project's own rule, as mago-migrate finds them in a PHPStan configuration.
 *
 * @implements Rule<FuncCall>
 */
final class NoVarDumpRule implements Rule
{
    public function getNodeType(): string
    {
        return FuncCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Node\Name || 'var_dump' !== $scope->resolveName($node->name)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf('Remove the var_dump() call in %s.', $scope->isInClass() ? $scope->getClassReflection()->getName() : 'global code'))
                ->identifier('fixture.noVarDump')
                ->build(),
        ];
    }
}
