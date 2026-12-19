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

        // PDepend also counts the public properties of the anonymous classes in the class's methods.
        foreach (Nodes::within($file, $class, NodeKind::Property) as $property) {
            if ($this->inAnonymousClass($file, $property) && ClassLike::isPublic($file, $property)) {
                $count += ClassLike::propertyCount($file, $property);
            }
        }

        if ($count < $this->minimum) {
            return;
        }

        $name = ClassLike::name($file, $class);
        $context->report(Issue::new(\sprintf('The %s %s has %d public methods and attributes. Consider reducing the number of public items to less than %d.', ClassLike::label($class), $name, $count, $this->minimum), $class->span));
    }

    private function inAnonymousClass(SourceFile $file, Node $property): bool
    {
        foreach ($file->getAncestors($property) as $ancestor) {
            if (NodeKind::AnonymousClass === $ancestor->kind) {
                return true;
            }

            if (\in_array($ancestor->kind, ClassLike::KINDS, true)) {
                return false;
            }
        }

        return false;
    }
}
