<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Rule;

use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;
use MagoMigrate\Extension\Scope;

/**
 * PHPMD's StaticAccess: a static method call on a named class, not on self, static, parent or a variable.
 * Like PHPMD, a call whose result is accessed again (`Foo::create()->run()`) is not reported.
 */
final class StaticAccess implements Rule
{
    public const string CODE = 'phpmd-static-access';

    private const array MEMBER_ACCESSES = [
        NodeKind::MethodCall, NodeKind::NullSafeMethodCall, NodeKind::StaticMethodCall,
        NodeKind::PropertyAccess, NodeKind::NullSafePropertyAccess, NodeKind::StaticPropertyAccess,
        NodeKind::ClassConstantAccess, NodeKind::MethodPartialApplication, NodeKind::StaticMethodPartialApplication,
    ];

    /**
     * @param list<string> $exceptions class names allowed to be called statically
     * @param string       $ignorePattern regular expression of method names allowed to be called statically
     */
    public function __construct(
        private readonly array $exceptions = [],
        private readonly string $ignorePattern = '',
    ) {
        // A warning would reach Mago through the worker's stdout.
        if ('' !== $ignorePattern && false === @preg_match($ignorePattern, '')) {
            throw new \InvalidArgumentException(\sprintf('StaticAccess ignorepattern "%s" is not a valid regular expression.', $ignorePattern));
        }
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD StaticAccess', 'Reports static method calls on a named class.', Level::Error, true, [NodeKind::StaticMethodCall, NodeKind::StaticMethodPartialApplication]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $scope = Scope::of($file, $context->node);
        [$class, $method] = $context->getChildren() + [null, null];
        if (null === $scope || null === $class || null === $method) {
            return;
        }

        $identifier = $file->getChildren($class)[0] ?? null;
        if (null === $identifier || NodeKind::Identifier !== $identifier->kind) {
            return;
        }

        $name = ltrim($file->getResolvedName($identifier)->name ?? $file->getText($identifier), '\\');
        if (\in_array($name, $this->exceptions, true) || $this->isChained($context)) {
            return;
        }

        if ('' !== $this->ignorePattern && 1 === preg_match($this->ignorePattern, $file->getText($method))) {
            return;
        }

        $context->report(Issue::new(\sprintf("Avoid using static access to class '%s' in %s '%s'.", $name, Scope::kind($scope), Scope::name($file, $scope)), $context->node->span));
    }

    /** PHPMD reads `Foo::create()->run()` as one member chain whose first element is not the class. */
    private function isChained(LintContext $context): bool
    {
        $file = $context->file;
        $call = $context->getParent();
        $expression = null === $call ? null : $file->getParent($call);
        $member = null === $expression ? null : $file->getParent($expression);
        if (null === $member || !\in_array($member->kind, self::MEMBER_ACCESSES, true)) {
            return false;
        }

        return ($file->getChildren($member)[0] ?? null)?->id === $expression->id;
    }
}
