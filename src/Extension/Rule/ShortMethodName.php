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
use MagoMigrate\Extension\ClassLike;
use MagoMigrate\Extension\Scope;

/**
 * PHPMD's ShortMethodName: methods and functions with a name shorter than the minimum.
 */
final class ShortMethodName implements Rule
{
    public const string CODE = 'phpmd-short-method-name';

    /**
     * @param list<string> $exceptions
     */
    public function __construct(
        private readonly int $minimum = 3,
        private readonly array $exceptions = [],
    ) {
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD ShortMethodName', 'Reports methods and functions with short names.', Level::Error, true, [...ClassLike::KINDS, NodeKind::Function]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $node = $context->node;
        // Methods are read from their class, which holds the name PHPMD reports; an anonymous class's are not checked.
        $functions = NodeKind::Function === $node->kind ? [$node] : array_filter(ClassLike::members($file, $node), static fn (Node $member): bool => NodeKind::Method === $member->kind);
        $parent = NodeKind::Function === $node->kind ? '' : ClassLike::name($file, $node);
        foreach ($functions as $function) {
            $name = Scope::name($file, $function);
            if (\strlen($name) < $this->minimum && !\in_array($name, $this->exceptions, true)) {
                $context->report(Issue::new(\sprintf('Avoid using short method names like %s::%s(). The configured minimum method name length is %d.', $parent, $name, $this->minimum), $function->span));
            }
        }
    }
}
