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

/**
 * PHPMD's ExcessivePublicCount: classes and traits with at least the minimum number of public methods
 * and properties, static ones included, constants and promoted properties not.
 */
final class ExcessivePublicCount implements Rule
{
    public const string CODE = 'phpmd-excessive-public-count';

    public function __construct(
        private readonly int $minimum = 45,
    ) {
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD ExcessivePublicCount', 'Reports classes with many public members.', Level::Error, true, [NodeKind::Class_, NodeKind::Trait]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $class = $context->node;
        $count = 0;
        foreach (ClassLike::members($file, $class) as $member) {
            if (ClassLike::isPublic($file, $member)) {
                $count += match ($member->kind) {
                    NodeKind::Method => 1,
                    NodeKind::Property => ClassLike::propertyCount($file, $member),
                    default => 0,
                };
            }
        }

        if ($count < $this->minimum) {
            return;
        }

        $name = ClassLike::name($file, $class);
        $context->report(Issue::new(\sprintf('The %s %s has %d public methods and attributes. Consider reducing the number of public items to less than %d.', ClassLike::label($class), $name, $count, $this->minimum), $class->span));
    }
}
