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
 * PHPMD's ExcessiveClassLength: classes of at least the minimum number of lines, counted from the
 * class keyword or its modifiers to the closing brace.
 */
final class ExcessiveClassLength implements Rule
{
    public const string CODE = 'phpmd-excessive-class-length';

    public function __construct(
        private readonly int $minimum = 1000,
    ) {
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD ExcessiveClassLength', 'Reports long classes.', Level::Error, true, [NodeKind::Class_]);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        $class = $context->node;
        $lines = ClassLike::line($file, $class->span->end) - ClassLike::startLine($file, $class) + 1;
        if ($lines < $this->minimum) {
            return;
        }

        $context->report(Issue::new(\sprintf('The class %s has %d lines of code. Current threshold is %d. Avoid really long classes.', ClassLike::name($file, $class), $lines, $this->minimum), $class->span));
    }
}
