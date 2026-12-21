<?php

declare(strict_types=1);

namespace MagoMigrate\Arkitect;

use Arkitect\Analyzer\ClassDependency;
use Arkitect\Analyzer\ClassDescription;
use Arkitect\Analyzer\FullyQualifiedClassName;
use Arkitect\Expression\ForClasses\DependsOnlyOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotDependsOnTheseNamespaces;
use Arkitect\Expression\ForClasses\NotHaveDependencyOutsideNamespace;
use Arkitect\Rules\Violation;
use Arkitect\Rules\Violations;
use MagoMigrate\Extension\ArkitectExtension;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Parity\Finding;

/**
 * Reads a `mago guard` issue as the violations phpArkitect gives the rules' expressions for that
 * dependency of the class around it.
 */
final readonly class GuardViolations
{
    /** Mago reports a `use` statement apart from the code using the class. */
    public const string USE_CODE = 'disallowed-use';

    /** phpArkitect does not count a static property read. */
    public const string STATIC_PROPERTY_CODE = 'disallowed-static-property';

    private const string EXTENDS_CODE = 'disallowed-extends';

    /**
     * @param array<int, list<int>> $guarded the positions of the shoulds guard checks, by rule index
     */
    public function __construct(
        private Config $config,
        private ClassIndex $index,
        private array $guarded,
    ) {
    }

    /**
     * The shoulds guard checks, as the migration gives them to the plugin; without the plugin,
     * every dependency expression of a rule guard took.
     *
     * @return array<int, list<int>> positions by rule index
     */
    public static function guarded(Migration $migration, Config $config): array
    {
        $environment = $migration->extensionHosts[ArkitectMigrator::EXTENSION_HOST]['environment'][ArkitectExtension::VARIABLE] ?? null;
        if (null !== $environment) {
            return ArkitectExtension::guarded($environment);
        }

        $guarded = [];
        foreach ($config->rules() as $position => $rule) {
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

    /**
     * For the rule guard names, and any other rule guard checks that the dependency breaks too, as
     * guard reports a dependency once.
     *
     * @return array{array{name: string, start: int, body: int, end: int}|null, int, string, list<array{Rule, Violation}>} the class, the line as phpArkitect gives it, the dependency, and the violations by rule
     */
    public function read(Finding $issue, Rule $named): array
    {
        $class = $this->index->classAt($issue->file, $issue->line);
        // phpArkitect reports a class's parent on the class's first line; an anonymous class's on its own.
        $line = self::EXTENDS_CODE === $issue->check && null !== $class && $issue->line <= $class['body'] ? $class['start'] : $issue->line;
        $dependency = self::dependency($issue);
        if (null === $class) {
            return [null, $line, $dependency, []];
        }

        $description = self::describe($class['name'], [new ClassDependency($dependency, $line)]);
        $violations = [];
        foreach ($this->config->rules() as $rule) {
            $positions = $this->guarded[$rule->index] ?? ($rule === $named ? array_keys($rule->shoulds) : []);
            if ([] === $positions || !\in_array(realpath($issue->file) ?: $issue->file, $this->config->sets[$rule->set]->files, true) || !self::selects($rule, $description)) {
                continue;
            }
            $found = new Violations();
            foreach ($positions as $position) {
                $rule->shoulds[$position]->evaluate($description, $found, $rule->because);
            }
            foreach ($found->toArray() as $violation) {
                if ($violation instanceof Violation) {
                    $violations[] = [$rule, new Violation($class['name'], $violation->getError(), $line, $this->config->sets[$rule->set]->relativePath(realpath($issue->file) ?: $issue->file))];
                }
            }
        }

        return [$class, $line, $dependency, $violations];
    }

    /** The class a guard issue names. */
    public static function dependency(Finding $issue): string
    {
        return 1 === preg_match('/`([^`]+)`/', $issue->message, $matches) ? ltrim($matches[1], '\\') : $issue->message;
    }

    public static function selects(Rule $rule, ClassDescription $description): bool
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
    public static function describe(string $class, array $dependencies): ClassDescription
    {
        return new ClassDescription(FullyQualifiedClassName::fromString('' === $class ? 'Any' : $class), $dependencies, [], [], false, false, false, false, false, false, [], [], [], '');
    }
}
