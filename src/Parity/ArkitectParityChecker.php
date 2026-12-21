<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use Arkitect\Analyzer\ClassDependency;
use Arkitect\Analyzer\ClassDescription;
use Arkitect\Analyzer\FullyQualifiedClassName;
use Arkitect\Expression\ForClasses\DependsOnlyOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotHaveDependencyOutsideNamespace;
use Arkitect\Rules\Violation;
use Arkitect\Rules\Violations;
use MagoMigrate\Arkitect\ArkitectMigrator;
use MagoMigrate\Arkitect\ClassIndex;
use MagoMigrate\Arkitect\Config;
use MagoMigrate\Arkitect\ConfigLoader;
use MagoMigrate\Arkitect\Rule;
use MagoMigrate\Extension\Arkitect\ArkitectRules;
use MagoMigrate\Extension\ArkitectExtension;
use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;

/**
 * Runs phpArkitect, `mago guard` and the phpArkitect plugin with the migrated configuration and
 * compares their violations rule by rule, by file, line and message: `Class: error` in phpArkitect's
 * words. A guard issue names the class used only: its message is the one phpArkitect gives the
 * rule's expressions for that dependency of the class around it.
 *
 * phpArkitect reports some violations on no line (a class that should be final) or line -1 (a
 * `@return` class): those, and those on another line of the same statement, are paired by message.
 */
final readonly class ArkitectParityChecker
{
    /** Mago reports a `use` statement apart from the code using the class. */
    private const string USE_CODE = 'disallowed-use';

    private const string EXTENDS_CODE = 'disallowed-extends';

    public function __construct(
        private ArkitectRunner $arkitect,
        private MagoRunner $mago,
        private ConfigWriter $writer = new ConfigWriter(),
        private ConfigLoader $loader = new ConfigLoader(),
    ) {
    }

    /**
     * @return list<Comparison> one per rule, in the configuration's order
     */
    public function check(Migration $migration, string $file): array
    {
        $config = $this->loader->load($file);
        $index = new ClassIndex($config->files());
        $rules = $config->rules();
        $labels = [];
        foreach ($rules as $rule) {
            $labels[$rule->index] = $rule->label();
        }

        $toml = tempnam(sys_get_temp_dir(), 'mago-migrate-').'.toml';
        try {
            file_put_contents($toml, $this->writer->write($migration));
            $arkitect = $this->arkitect->run($config->file, $config->directory());
            $guard = [] === $migration->guardRestrictions() && [] === $migration->guardRules() ? [] : $this->mago->guardIssues($toml, $config->directory());
            $plugin = [] === $migration->extensionHosts ? [] : $this->mago->analyzeIssues($toml, $config->directory(), [ArkitectRules::ISSUE_CODE]);
        } finally {
            @unlink($toml);
            @unlink(substr($toml, 0, -5));
        }

        $source = $this->sourceFindings($arkitect, $config, $labels, $index);
        $environment = $migration->extensionHosts[ArkitectMigrator::EXTENSION_HOST]['environment'][ArkitectExtension::VARIABLE] ?? null;
        $guarded = null === $environment ? self::guardedWithoutPlugin($migration, $rules) : ArkitectExtension::guarded($environment);
        $mago = [];
        foreach ($guard as $finding) {
            $rule = null === $finding->reason ? null : Rule::indexOf($finding->reason);
            if (null === $rule || self::USE_CODE === $finding->check) {
                continue;
            }
            $mago = [...$mago, ...$this->guardFindings($finding, $config, $rules[$rule - 1], $guarded, $labels, $index)];
        }
        foreach ($plugin as $finding) {
            $rule = null === $finding->reason ? null : Rule::indexOf($finding->reason);
            if (null !== $rule) {
                $mago[] = new Finding($finding->file, $finding->line, $labels[$rule], $finding->message, $finding->endLine);
            }
        }

        $comparisons = [];
        foreach ($migration->translations as $position => $translation) {
            $label = $labels[$position + 1] ?? $translation->sourceRule;
            $comparison = self::compare(
                array_values(array_filter($source, static fn (Finding $finding): bool => $finding->check === $label)),
                array_values(array_filter($mago, static fn (Finding $finding): bool => $finding->check === $label)),
            );
            $comparisons[] = new Comparison([$translation->sourceRule], $translation->magoCodes(), ...$comparison);
        }

        return $comparisons;
    }

    /**
     * phpArkitect's JSON names the class and the error, not the rule: the rule is the first whose
     * expressions describe themselves as the error ends.
     *
     * @param list<array{class: string, error: string, line: int|null}> $violations
     * @param Config             $config
     * @param array<int, string> $labels
     *
     * @return list<Finding>
     */
    private function sourceFindings(array $violations, Config $config, array $labels, ClassIndex $index): array
    {
        $findings = [];
        $seen = [];
        foreach ($violations as $violation) {
            $file = $index->fileOf($violation['class']);
            $candidates = [];
            $selecting = [];
            foreach ($config->rules() as $rule) {
                foreach ($rule->shoulds as $should) {
                    $description = $should->describe(self::describe($violation['class'], []), $rule->because)->toString();
                    if ($violation['error'] !== $description && !str_ends_with($violation['error'], ', but '.$description)) {
                        continue;
                    }
                    $candidates[] = $rule;
                    if ((null === $file || \in_array($file, $config->sets[$rule->set]->files, true)) && self::selects($rule, self::describe($violation['class'], []))) {
                        $selecting[] = $rule;
                    }
                    break;
                }
            }
            // Rules worded alike: the ones taking the class, in turn when it breaks several.
            $pool = [] === $selecting ? $candidates : $selecting;
            $key = $violation['class']."\0".$violation['error'];
            $seen[$key] = ($seen[$key] ?? -1) + 1;
            $owner = [] === $pool ? null : $pool[$seen[$key] % \count($pool)];
            $findings[] = new Finding(
                $file ?? $violation['class'],
                max(0, $violation['line'] ?? 0),
                null === $owner ? '(unknown rule)' : $labels[$owner->index],
                $violation['class'].': '.$violation['error'],
            );
        }

        return $findings;
    }

    /**
     * The violations phpArkitect would report for a dependency guard reports, in its words: for
     * the rule guard names, and any other rule guard checks that the dependency breaks too, as
     * guard reports a dependency once.
     *
     * @param array<int, list<int>> $guarded
     * @param array<int, string>    $labels
     *
     * @return list<Finding>
     */
    private function guardFindings(Finding $finding, Config $config, Rule $named, array $guarded, array $labels, ClassIndex $index): array
    {
        $class = $index->classAt($finding->file, $finding->line);
        // phpArkitect reports a class's parent on the class's first line; an anonymous class's on its own.
        $line = self::EXTENDS_CODE === $finding->check && null !== $class && $finding->line <= $class['body'] ? $class['start'] : $finding->line;
        $dependency = 1 === preg_match('/`([^`]+)`/', $finding->message, $matches) ? ltrim($matches[1], '\\') : $finding->message;
        if (null === $class) {
            return [new Finding($finding->file, $line, $labels[$named->index], \sprintf('(no class): depends on %s (%s)', $dependency, $finding->check), $finding->endLine)];
        }

        $description = self::describe($class['name'], [new ClassDependency($dependency, $line)]);
        $findings = [];
        foreach ($config->rules() as $rule) {
            $positions = $guarded[$rule->index] ?? ($rule === $named ? array_keys($rule->shoulds) : []);
            if ([] === $positions || !\in_array(realpath($finding->file) ?: $finding->file, $config->sets[$rule->set]->files, true) || !self::selects($rule, $description)) {
                continue;
            }
            $violations = new Violations();
            foreach ($positions as $position) {
                $rule->shoulds[$position]->evaluate($description, $violations, $rule->because);
            }
            foreach ($violations->toArray() as $violation) {
                if ($violation instanceof Violation) {
                    $findings[] = new Finding($finding->file, $line, $labels[$rule->index], $class['name'].': '.$violation->getError(), $finding->endLine, $finding->check);
                }
            }
        }

        return [] === $findings ? [new Finding($finding->file, $line, $labels[$named->index], \sprintf('%s: depends on %s (%s)', $class['name'], $dependency, $finding->check), $finding->endLine, $finding->check)] : $findings;
    }

    /**
     * Without the plugin, every dependency expression of a rule guard took is guard's.
     *
     * @param list<Rule> $rules
     *
     * @return array<int, list<int>>
     */
    private static function guardedWithoutPlugin(Migration $migration, array $rules): array
    {
        $guarded = [];
        foreach ($rules as $position => $rule) {
            $translation = $migration->translations[$position] ?? null;
            if (null === $translation || ([] === $translation->guardRestrictions && [] === $translation->guardRules)) {
                continue;
            }
            foreach ($rule->shoulds as $index => $should) {
                if ($should instanceof NotDependsOnTheseNamespaces || $should instanceof DependsOnlyOnTheseNamespaces || $should instanceof NotHaveDependencyOutsideNamespace) {
                    $guarded[$rule->index][] = $index;
                }
            }
        }

        return $guarded;
    }

    private static function selects(Rule $rule, ClassDescription $description): bool
    {
        if ($description->residesInOneOf(...$rule->except)) {
            return false;
        }
        foreach ($rule->thats as $that) {
            $violations = new Violations();
            $that->evaluate($description, $violations, $rule->because);
            if ($violations->count() > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<ClassDependency> $dependencies
     */
    private static function describe(string $class, array $dependencies): ClassDescription
    {
        return new ClassDescription(FullyQualifiedClassName::fromString('' === $class ? 'Any' : $class), $dependencies, [], [], false, false, false, false, false, false, [], [], [], '');
    }

    /** php-parser starts a parameter or a property at its attributes, Mago reports its type: that many lines below at most. */
    private const int ATTRIBUTE_LINES = 10;

    private const array TYPE_CODES = ['disallowed-parameter-type', 'disallowed-property-type'];

    /**
     * Same file, line and message first; then same file and message: a plugin issue, on the class
     * name, when phpArkitect gives no line; a guard issue on a parameter or property type a few
     * lines below phpArkitect's; closest first.
     *
     * @param list<Finding> $source
     * @param list<Finding> $mago
     *
     * @return array{list<Finding>, list<Finding>, list<Finding>, list<Finding>} matched, source only, Mago only, Mago matched
     */
    private static function compare(array $source, array $mago): array
    {
        $matched = [];
        $matchedMago = [];
        $unmatched = [];
        foreach ($source as $finding) {
            foreach ($mago as $key => $candidate) {
                if ($candidate->file === $finding->file && $candidate->line === $finding->line && $candidate->message === $finding->message) {
                    $matched[] = $finding;
                    $matchedMago[] = $candidate;
                    unset($mago[$key]);

                    continue 2;
                }
            }
            $unmatched[] = $finding;
        }

        $pairs = [];
        foreach ($unmatched as $sourceKey => $finding) {
            foreach ($mago as $magoKey => $candidate) {
                if ($candidate->file === $finding->file && $candidate->message === $finding->message && ((0 === $finding->line && null === $candidate->reason) || (\in_array($candidate->reason, self::TYPE_CODES, true) && $candidate->line > $finding->line && $candidate->line - $finding->line <= self::ATTRIBUTE_LINES))) {
                    $pairs[] = [abs($candidate->line - $finding->line), $sourceKey, $magoKey];
                }
            }
        }
        sort($pairs);
        $sourceOnly = $unmatched;
        foreach ($pairs as [, $sourceKey, $magoKey]) {
            if (isset($sourceOnly[$sourceKey], $mago[$magoKey])) {
                $matched[] = $sourceOnly[$sourceKey];
                $matchedMago[] = $mago[$magoKey];
                unset($sourceOnly[$sourceKey], $mago[$magoKey]);
            }
        }

        return [$matched, array_values($sourceOnly), array_values($mago), $matchedMago];
    }
}
