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
 * PHPMD's LongClassName: classes, interfaces, traits and enums with a name longer than the maximum,
 * once the listed prefix and suffix are taken off.
 */
final class LongClassName implements Rule
{
    public const string CODE = 'phpmd-long-class-name';

    /**
     * @param list<string> $prefixes
     * @param list<string> $suffixes
     */
    public function __construct(
        private readonly int $maximum = 40,
        private readonly array $prefixes = [],
        private readonly array $suffixes = [],
    ) {
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD LongClassName', 'Reports classes with long names.', Level::Error, true, ClassLike::KINDS);
    }

    public function lint(LintContext $context): void
    {
        $name = ClassLike::name($context->file, $context->node);
        if (ClassLike::lengthWithout($name, $this->prefixes, $this->suffixes) <= $this->maximum) {
            return;
        }

        $context->report(Issue::new(\sprintf('Avoid excessively long class names like %s. Keep class name length under %d.', $name, $this->maximum), $context->node->span));
    }
}
