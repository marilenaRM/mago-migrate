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
 * PHPMD's DepthOfInheritance, PDepend's `dit`: one per parent class, and one more for the first parent
 * PDepend did not parse, a vendor or built-in class, where the chain ends: see {@see Hierarchy}.
 */
final readonly class DepthOfInheritance implements ClassRule
{
    public const string CODE = 'phpmd-depth-of-inheritance';

    /**
     * @param bool $strict PHPMD's `maximum` property reports above the threshold, `minimum` at it
     */
    public function __construct(
        private int $threshold = 6,
        private bool $strict = false,
    ) {
    }

    public function code(): string
    {
        return self::CODE;
    }

    public function check(AfterFileAnalysisContext $context, SourceFile $file, Node $class, string $name, Hierarchy $hierarchy): void
    {
        $parents = $hierarchy->parents($name);
        $last = end($parents);
        $depth = \count($parents) + (false !== $last && null === $hierarchy->project($last) ? 1 : 0);
        if ($this->strict ? $depth > $this->threshold : $depth >= $this->threshold) {
            $context->report(Level::Error, self::CODE, Issue::new(\sprintf('The class %s has %d parents. Consider to reduce the depth of this class hierarchy to under %d.', ClassLike::name($file, $class), $depth, $this->threshold), $class->span));
        }
    }
}
