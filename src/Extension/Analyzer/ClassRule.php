<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Analyzer;

use Mago\Sdk\Analyzer\AfterFileAnalysisContext;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\SourceFile;

/**
 * A PHPMD rule on classes that needs the class hierarchy, run by the analyzer plugin.
 */
interface ClassRule
{
    /** The issue code, without the plugin's prefix. */
    public function code(): string;

    /**
     * @param string $name the class's lowercase fully qualified name
     */
    public function check(AfterFileAnalysisContext $context, SourceFile $file, Node $class, string $name, Hierarchy $hierarchy): void;
}
