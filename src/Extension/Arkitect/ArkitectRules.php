<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Arkitect;

use Arkitect\Analyzer\ClassDescription;
use Arkitect\Rules\Specs;
use Arkitect\Rules\Violation;
use Arkitect\Rules\Violations;
use Mago\Sdk\Analyzer\AfterFileAnalysisContext;
use Mago\Sdk\Analyzer\AfterFileAnalysisHook;
use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\Plugin;
use Mago\Sdk\Analyzer\PluginDefinition;
use Mago\Sdk\Analyzer\PluginRegistry;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use MagoMigrate\Arkitect\Config;
use MagoMigrate\Arkitect\ConfigLoader;
use MagoMigrate\Arkitect\Rule;

/**
 * Runs phpArkitect's rules on the classes of each file as Mago reads them. For a rule `mago guard`
 * checks, only the dependencies guard does not see are given to its expressions.
 *
 * Reports in phpArkitect's words, `Class: error`, the rule's tag as last note.
 */
final class ArkitectRules implements Plugin, AfterFileAnalysisHook
{
    public const string PLUGIN = 'mago-migrate-phparkitect';

    public const string CODE = 'phparkitect-rule';

    public const string ISSUE_CODE = self::PLUGIN.'/'.self::CODE;

    /** @var array<string, list<Rule>> the rules of the class sets listing each file, by real path */
    private array $rules = [];

    /**
     * @param array<int, list<int>> $guarded the positions of the shoulds guard checks, by rule index
     */
    public function __construct(
        private readonly Config $config,
        private readonly array $guarded = [],
    ) {
        foreach ($config->sets as $set) {
            foreach ($set->files as $file) {
                $this->rules[$file] = [...$this->rules[$file] ?? [], ...$set->rules];
            }
        }
    }

    public function getDefinition(): PluginDefinition
    {
        return new PluginDefinition(self::PLUGIN, 'phpArkitect rules for Mago', 'phpArkitect rules mago guard cannot check.', [], true);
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
        // Mago names files relative to its workspace, the configuration's directory; the worker may run elsewhere.
        $absolute = str_starts_with($file->path, '/') ? $file->path : $this->config->directory().'/'.$file->path;
        $path = realpath($absolute) ?: $absolute;
        $rules = $this->rules[$path] ?? [];
        if ([] === $rules) {
            return;
        }

        foreach ((new DescriptionBuilder($file, $this->config->parseCustomAnnotations))->describe($path) as [$class, $full, $hidden]) {
            foreach ($rules as $rule) {
                foreach ($this->check($rule, $full, $hidden) as $violation) {
                    $issue = Issue::new($violation->getFqcn().': '.$violation->getError(), $this->span($file, $class, $violation->getLine()))->withNote($rule->tag());
                    $context->report(Level::Error, self::CODE, $issue);
                }
            }
        }
    }

    /**
     * ArchRule::check(), the guarded expressions given only what guard does not see.
     *
     * @return list<Violation>
     */
    public function check(Rule $rule, ClassDescription $full, ClassDescription $hidden): array
    {
        if ($full->residesInOneOf(...$rule->except)) {
            return [];
        }
        $specs = ConfigLoader::property($rule->archRule, 'thats', \Arkitect\Rules\ArchRule::class);
        if (!$specs instanceof Specs || !$specs->allSpecsAreMatchedBy($full, $rule->because)) {
            return [];
        }
        $violations = new Violations();
        foreach ($rule->shoulds as $position => $should) {
            $should->evaluate(\in_array($position, $this->guarded[$rule->index] ?? [], true) ? $hidden : $full, $violations, $rule->because);
        }

        return array_values(array_filter($violations->toArray(), static fn (mixed $violation): bool => $violation instanceof Violation));
    }

    /** The violation's line, from its first character to its end; the class name when it has none. */
    private function span(SourceFile $file, Node $class, ?int $line): Span
    {
        if (null === $line || $line < 1) {
            foreach ($file->getChildren($class) as $child) {
                if (NodeKind::LocalIdentifier === $child->kind) {
                    return $child->span;
                }
            }

            return $class->span;
        }

        $start = 0;
        for ($current = 1; $current < $line; ++$current) {
            $next = strpos($file->contents, "\n", $start);
            if (false === $next) {
                break;
            }
            $start = $next + 1;
        }
        $end = strpos($file->contents, "\n", $start);
        $end = false === $end ? \strlen($file->contents) : $end;
        $indent = \strlen(substr($file->contents, $start, $end - $start)) - \strlen(ltrim(substr($file->contents, $start, $end - $start)));

        return new Span(min($start + $indent, $end), max($end, $start + $indent));
    }
}
