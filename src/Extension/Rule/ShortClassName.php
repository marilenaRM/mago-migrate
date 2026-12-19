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
 * PHPMD's ShortClassName: classes, interfaces, traits and enums with a name shorter than the minimum.
 */
final class ShortClassName implements Rule
{
    public const string CODE = 'phpmd-short-class-name';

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
        return new RuleDefinition(self::CODE, 'PHPMD ShortClassName', 'Reports classes with short names.', Level::Error, true, ClassLike::KINDS);
    }

    public function lint(LintContext $context): void
    {
        $name = ClassLike::name($context->file, $context->node);
        if (\strlen($name) >= $this->minimum || \in_array($name, $this->exceptions, true)) {
            return;
        }

        $context->report(Issue::new(\sprintf('Avoid classes with short names like %s. Configured minimum length is %d.', $name, $this->minimum), $context->node->span));
    }
}
