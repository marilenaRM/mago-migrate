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
        ClassLike::assertPattern('StaticAccess', $ignorePattern);
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD StaticAccess', 'Reports static method calls on a named class.', Level::Error, true, [NodeKind::Method, NodeKind::Function]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $scope = $context->node;
        if (Nodes::inAnonymousClass($file, $scope)) {
            return;
        }
        foreach (Nodes::within($file, $scope, NodeKind::StaticMethodCall, NodeKind::StaticMethodPartialApplication) as $call) {
            if (Nodes::belongsTo($file, $call, $scope) && null !== $name = $this->reportedClass($file, $call)) {
                $context->report(Issue::new(\sprintf("Avoid using static access to class '%s' in %s '%s'.", $name, Scope::kind($scope), Scope::name($file, $scope)), $call->span));
            }
        }
    }

    private function reportedClass(SourceFile $file, Node $call): ?string
    {
        [$class, $method] = $file->getChildren($call) + [null, null];
        $identifier = null === $class ? null : ($file->getChildren($class)[0] ?? null);
        if (null === $method || null === $identifier || NodeKind::Identifier !== $identifier->kind) {
            return null;
        }

        $name = ltrim($file->getResolvedName($identifier)->name ?? $file->getText($identifier), '\\');
        if (\in_array($name, $this->exceptions, true) || $this->isChained($file, $call)) {
            return null;
        }

        if ('' !== $this->ignorePattern && 1 === preg_match($this->ignorePattern, $file->getText($method))) {
            return null;
        }

        return $this->displayed($file, $identifier, $name);
    }

    /**
     * The class as PDepend names it: as written when fully qualified, with a leading backslash when
     * imported, relative to the namespace otherwise.
     */
    private function displayed(SourceFile $file, Node $identifier, string $resolved): string
    {
        $written = $file->getText($identifier);
        if (str_starts_with($written, '\\')) {
            return $written;
        }

        // Mago reads `namespace\Foo` as imported; PDepend, as relative to the namespace.
        $imported = true === $file->getResolvedName($identifier)?->imported && 0 !== stripos($written, 'namespace\\');

        return $imported ? '\\'.$resolved : $resolved;
    }

    /** PHPMD reads `Foo::create()->run()` as one member chain whose first element is not the class. */
    private function isChained(SourceFile $file, Node $node): bool
    {
        $call = $file->getParent($node);
        $expression = null === $call ? null : $file->getParent($call);
        $member = null === $expression ? null : $file->getParent($expression);
        if (null === $member || !\in_array($member->kind, self::MEMBER_ACCESSES, true)) {
            return false;
        }

        return ($file->getChildren($member)[0] ?? null)?->id === $expression->id;
    }
}
