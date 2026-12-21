<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Analyzer;

use Mago\Sdk\Analyzer\AfterFileAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\SourceFile;
use MagoMigrate\Extension\ClassLike;

/**
 * PHPMD's NumberOfChildren, PDepend's `nocc`: the classes of the project that extend the class directly.
 */
final readonly class NumberOfChildren implements ClassRule
{
    public const string CODE = 'phpmd-number-of-children';

    public function __construct(
        private int $minimum = 15,
    ) {
    }

    public function code(): string
    {
        return self::CODE;
    }

    public function check(AfterFileAnalysisContext $context, SourceFile $file, Node $class, string $name, Hierarchy $hierarchy): void
    {
        $children = \count($hierarchy->children($name));
        if ($children >= $this->minimum) {
            $context->report(Level::Error, self::CODE, Issue::new(\sprintf('The class %s has %d children. Consider to rebalance this class hierarchy to keep number of children under %d.', ClassLike::name($file, $class), $children, $this->minimum), $class->span));
        }
    }
}
