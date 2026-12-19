<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Rule;

use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;
use MagoMigrate\Extension\ClassLike;
use MagoMigrate\Extension\Nodes;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\SourceFile;
use MagoMigrate\Extension\Scope;

/**
 * PHPMD's BooleanGetMethodName: a `get…()` method whose docblock says it returns a bool. Like PHPMD,
 * a native `: bool` return type alone is not read.
 */
final class BooleanGetMethodName implements Rule
{
    public const string CODE = 'phpmd-boolean-get-method-name';

    public function __construct(
        private readonly bool $checkParameterizedMethods = false,
    ) {
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD BooleanGetMethodName', 'Reports get methods returning a boolean.', Level::Error, true, ClassLike::KINDS);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        foreach (ClassLike::members($file, $context->node) as $method) {
            if (NodeKind::Method !== $method->kind) {
                continue;
            }

            $name = Scope::name($file, $method);
            if (1 !== preg_match('(^_?get)i', $name) || 1 !== preg_match('(\*\s*@return\s+bool(ean)?\s)i', Nodes::docComment($file, $method))) {
                continue;
            }

            if (!$this->checkParameterizedMethods || 0 === $this->parameterCount($file, $method)) {
                $context->report(Issue::new(\sprintf("The '%s()' method which returns a boolean should be named 'is...()' or 'has...()'", $name), $method->span));
            }
        }
    }

    private function parameterCount(SourceFile $file, Node $method): int
    {
        foreach ($file->getChildren($method) as $child) {
            if (NodeKind::FunctionLikeParameterList === $child->kind) {
                return \count($file->getChildren($child));
            }
        }

        return 0;
    }
}
