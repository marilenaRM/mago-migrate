<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Arkitect\ArkitectBaseline;
use MagoMigrate\Arkitect\ClassIndex;
use MagoMigrate\Arkitect\Config;
use MagoMigrate\Arkitect\ConfigLoader;
use MagoMigrate\Arkitect\GuardViolations;
use MagoMigrate\Arkitect\Rule;
use MagoMigrate\Extension\Arkitect\ArkitectRules;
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

        $base = tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $toml = $base.'.toml';
        $baseline = $config->directory().'/'.ArkitectBaseline::FILE;
        try {
            // Both tools skip what the baseline holds.
            $migration = (new ArkitectBaseline($this->mago, $this->writer, $this->loader))->record($migration, $config->file, $config->directory(), $base.'.baseline.toml')->migration;
            // The mago.toml is a temporary file: the worker runs in the workspace, as Mago would start it next to the project's.
            $migration = $migration->withExtensionHosts(array_map(static fn (array $host): array => ['workingDirectory' => $config->directory()] + $host, $migration->extensionHosts));
            file_put_contents($toml, $this->writer->write($migration));
            $arkitect = $this->arkitect->run($config->file, $config->directory(), is_file($baseline) ? $baseline : null);
            $guard = [] === $migration->guardRestrictions() && [] === $migration->guardRules() ? [] : $this->mago->guardIssues($toml, $config->directory());
            $plugin = [] === $migration->extensionHosts ? [] : $this->mago->analyzeIssues($toml, $config->directory(), [ArkitectRules::ISSUE_CODE]);
        } finally {
            @unlink($toml);
            @unlink($base.'.baseline.toml');
            @unlink($base);
        }

        $source = $this->sourceFindings($arkitect, $config, $labels, $index);
        $reader = new GuardViolations($config, $index, GuardViolations::guarded($migration, $config));
        $mago = [];
        foreach ($guard as $finding) {
            $rule = null === $finding->reason ? null : Rule::indexOf($finding->reason);
            if (null === $rule || GuardViolations::USE_CODE === $finding->check) {
                continue;
            }
            $mago = [...$mago, ...$this->guardFindings($finding, $reader, $rules[$rule - 1], $labels)];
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
                    $description = $should->describe(GuardViolations::describe($violation['class'], []), $rule->because)->toString();
                    if ($violation['error'] !== $description && !str_ends_with($violation['error'], ', but '.$description)) {
                        continue;
                    }
                    $candidates[] = $rule;
                    if ((null === $file || \in_array($file, $config->sets[$rule->set]->files, true)) && GuardViolations::selects($rule, GuardViolations::describe($violation['class'], []))) {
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
     * The violations phpArkitect would report for a dependency guard reports, in its words.
     *
     * @param array<int, string> $labels
     *
     * @return list<Finding>
     */
    private function guardFindings(Finding $finding, GuardViolations $reader, Rule $named, array $labels): array
    {
        [$class, $line, $dependency, $violations] = $reader->read($finding, $named);
        if (null === $class) {
            return [new Finding($finding->file, $line, $labels[$named->index], \sprintf('(no class): depends on %s (%s)', $dependency, $finding->check), $finding->endLine)];
        }
        $findings = [];
        foreach ($violations as [$rule, $violation]) {
            $findings[] = new Finding($finding->file, $line, $labels[$rule->index], $violation->getFqcn().': '.$violation->getError(), $finding->endLine, $finding->check);
        }

        return [] === $findings ? [new Finding($finding->file, $line, $labels[$named->index], \sprintf('%s: depends on %s (%s)', $class['name'], $dependency, $finding->check), $finding->endLine, $finding->check)] : $findings;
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
