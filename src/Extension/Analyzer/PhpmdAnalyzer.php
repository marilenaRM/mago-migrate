<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Analyzer;

use Mago\Sdk\Analyzer\AfterFileAnalysisContext;
use Mago\Sdk\Analyzer\AfterFileAnalysisHook;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use MagoMigrate\Extension\ClassLike;
use MagoMigrate\Extension\Nodes;

/**
 * The PHPMD rules that need the class hierarchy, which a linter rule does not see. They run in
 * `mago analyze`, which holds the codebase, on every class PHPMD checks: named classes, not
 * interfaces, traits, enums or anonymous classes.
 */
final class PhpmdAnalyzer implements Plugin, AfterFileAnalysisHook
{
    public const string PLUGIN = 'mago-migrate-phpmd';

    private readonly HierarchyCache $cache;

    /**
     * @param list<ClassRule> $rules
     */
    public function __construct(
        private readonly array $rules,
    ) {
        $this->cache = new HierarchyCache();
    }

    /** Mago prefixes the issues of an analyzer plugin with its identifier. */
    public static function issueCode(string $code): string
    {
        return self::PLUGIN.'/'.$code;
    }

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(self::PLUGIN, 'PHPMD rules for Mago', 'PHPMD rules that need the codebase.', [], true);
    }

    public function register(PluginRegistry $registry): void
    {
        $registry->registerAfterFileAnalysisHook($this);
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::SourceText];
    }

    public function afterFileAnalysis(AfterFileAnalysisContext $context): void
    {
        $file = $context->analysis->getSourceFile();
        // Through this request's codebase only: see Hierarchy.
        $hierarchy = new Hierarchy($context->codebase, $this->cache);

        // A list, not a map by name: a file may declare a class twice, PHPMD checks both.
        $classes = [];
        foreach ($file->getNodes(NodeKind::Class_) as $class) {
            $classes[] = [self::className($file, $class), $class];
        }

        $names = array_values(array_unique(array_column($classes, 0)));
        $hierarchy->know($names);
        if ([] !== array_filter($this->rules, static fn (ClassRule $rule): bool => $rule instanceof NumberOfChildren)) {
            $hierarchy->knowChildren($names);
        }

        foreach ($classes as [$name, $class]) {
            foreach ($this->rules as $rule) {
                $rule->check($context, $file, $class, $name, $hierarchy);
            }
        }
    }

    private static function className(SourceFile $file, Node $class): string
    {
        return strtolower(ltrim(Nodes::namespaceAt($file, $class->span->start).'\\'.ClassLike::name($file, $class), '\\'));
    }
}
