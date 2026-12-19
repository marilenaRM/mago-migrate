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
use MagoMigrate\Extension\Scope;

/**
 * PHPMD's TooManyPublicMethods: classes with more public methods, static ones included, than the
 * maximum, the methods whose name matches the ignore pattern left out.
 */
final class TooManyPublicMethods implements Rule
{
    public const string CODE = 'phpmd-too-many-public-methods';

    public function __construct(
        private readonly int $maximum = 10,
        private readonly string $ignorePattern = '(^(set|get|is|has|with))i',
    ) {
        ClassLike::assertPattern('TooManyPublicMethods', $ignorePattern);
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD TooManyPublicMethods', 'Reports classes with many public methods.', Level::Error, true, [NodeKind::Class_]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $class = $context->node;
        $count = 0;
        foreach (ClassLike::members($file, $class) as $member) {
            if (NodeKind::Method === $member->kind && ClassLike::isPublic($file, $member) && ('' === $this->ignorePattern || 1 !== preg_match($this->ignorePattern, Scope::name($file, $member)))) {
                ++$count;
            }
        }

        if ($count <= $this->maximum) {
            return;
        }

        $name = ClassLike::name($file, $class);
        $context->report(Issue::new(\sprintf('The class %s has %d public methods. Consider refactoring %s to keep number of public methods under %d.', $name, $count, $name, $this->maximum), $class->span));
    }
}
