<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\AfterAnalysisContext;
use Mago\Sdk\Analyzer\AfterAnalysisHook;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\ProjectAnalysis;
use Mago\Sdk\Analyzer\ReferenceKind;
use Mago\Sdk\Analyzer\ReferenceOrigin;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;

/**
 * The members no living code reaches: what Mago's reference graph holds, walked from the code outside
 * classes and from what the frameworks use, as dead-code-detector walks PHPStan's.
 */
final readonly class DeadCode implements AfterAnalysisHook
{
    private const int BATCH = 4000;

    /** An enum's own methods, which use its cases. */
    private const array ENUM_METHODS = ['cases', 'from', 'tryfrom'];

    /** The frameworks, by provider name, with the start of a class name that tells the project has one of their packages. */
    private const array MARKERS = [
        'symfony' => ['symfony\\'],
        'twig' => ['twig\\', 'symfony\\bridge\\twig\\', 'symfony\\bundle\\frameworkbundle\\'],
        'doctrine' => ['doctrine\\orm\\', 'doctrine\\common\\eventmanager', 'doctrine\\bundle\\doctrinebundle\\'],
        'phpunit' => ['phpunit\\framework\\'],
    ];

    public function __construct(
        private Settings $settings,
    ) {
    }

    public function afterAnalysis(AfterAnalysisContext $context): void
    {
        $project = new Project($context->codebase);
        if ($this->isPartial($project)) {
            return;
        }
        $members = $project->members();
        $roots = new Roots($project);

        $frameworks = [
            'symfony' => new Symfony($this->settings),
            'twig' => new Twig(),
            'doctrine' => new Doctrine(),
            'phpunit' => new Phpunit(),
        ];
        foreach (self::MARKERS as $name => $markers) {
            if (!($this->settings->providers[$name] ?? self::hasOneOf($project, $markers))) {
                unset($frameworks[$name]);
            }
        }
        foreach ([new Libraries($this->settings), ...$frameworks] as $framework) {
            $framework->mark($roots);
        }
        if (isset($frameworks['twig'])) {
            $this->markTemplates($roots, $context->analysis);
        }

        $tests = $this->settings->ignoreTests ? new Tests($this->settings->testPaths, $context->codebase, $project) : null;
        [$graph, $alive] = $this->graph($project, $members, $context->analysis, $tests);
        foreach ($this->accesses($project, $members, $roots, $context->analysis) as [$source, $target, $file]) {
            if (null !== $tests && $tests->ignores($file, $target)) {
                continue;
            }
            null !== $source && isset($members[$source]) ? $graph[$source][$target] = true : $alive[$target] = true;
        }

        $dead = $members;
        $queue = [...$roots->keys(), ...array_keys($alive)];
        while (null !== $key = array_pop($queue)) {
            if (isset($dead[$key])) {
                unset($dead[$key]);
                array_push($queue, ...array_keys($graph[$key] ?? []));
            }
        }
        $dead = array_filter($dead, fn (Member $member): bool => !\in_array($member->kind->code(), $this->settings->ignored, true));

        foreach ($this->groups($dead, $graph) as $key => $others) {
            $issue = Issue::at($dead[$key]->message(), $dead[$key]->location);
            foreach ($others as $other) {
                $issue = $issue->withNote(\sprintf('Nor is what only it uses: `%s`.', $dead[$other]->label));
            }
            $context->report(Level::Error, $dead[$key]->kind->code(), $issue);
        }
    }

    /** Whether Mago analyses only a part of the project, as with `--staged` or a path: the uses in the rest are not known. */
    private function isPartial(Project $project): bool
    {
        $analysed = new Paths($this->settings->paths);
        $read = new Paths(['vendor', ...$this->settings->includes]);
        foreach (array_keys($project->otherFiles) as $file) {
            $depth = $analysed->depth($file);
            if (null !== $depth && $depth > ($read->depth($file) ?? -1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $markers
     */
    private static function hasOneOf(Project $project, array $markers): bool
    {
        foreach ($project->names as $name) {
            foreach ($markers as $marker) {
                if (str_starts_with($name, $marker)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, Member> $members
     *
     * @return array{array<string, array<string, true>>, array<string, true>} what each member uses, and what code outside them does
     */
    private function graph(Project $project, array $members, ProjectAnalysis $analysis, ?Tests $tests): array
    {
        $targets = [];
        foreach ($project->classes as $class => $metadata) {
            foreach ([[MemberKind::Method, $metadata->methods], [MemberKind::Constant, $metadata->constants], [MemberKind::EnumCase, $metadata->enumCases], [MemberKind::Read, $metadata->properties]] as [$kind, $names]) {
                foreach ($names as $name) {
                    $targets[] = [$kind, $class, $name];
                }
            }
        }

        $graph = $alive = [];
        foreach (array_chunk($targets, self::BATCH) as $batch) {
            foreach ($analysis->references->getMultipleReferencesTo(array_map(static fn (array $target): MemberIdentifier => new MemberIdentifier($target[1], $target[2]), $batch)) as $index => $references) {
                [$kind, $class, $name] = $batch[$index];
                foreach ($references as $reference) {
                    if (MemberKind::Read === $kind) {
                        $access = match ($reference->kind) {
                            ReferenceKind::PropertyRead => MemberKind::Read,
                            ReferenceKind::PropertyWrite => MemberKind::Write,
                            default => null,
                        };
                    } else {
                        $access = ReferenceKind::Body === $reference->kind || ReferenceKind::Signature === $reference->kind ? $kind : null;
                    }
                    if (null === $access) {
                        continue;
                    }
                    $source = $this->source($reference->source, $members);
                    foreach ($this->reached($project, $access, $class, $name, $reference->source) as $target) {
                        if (true === $tests?->ignoresFrom($reference->source, $target)) {
                            continue;
                        }
                        null === $source ? $alive[$target] = true : $graph[$source][$target] = true;
                    }
                }
            }
        }

        return [$graph, $alive];
    }

    /**
     * @return list<string> member keys
     */
    private function reached(Project $project, MemberKind $kind, string $class, string $name, ReferenceOrigin $source): array
    {
        if (MemberKind::Method === $kind && isset($project->cases[$class]) && \in_array($name, self::ENUM_METHODS, true)) {
            return !($this->settings->providers['enum'] ?? true) ? [] : array_map(static fn (string $case): string => Member::keyOf(MemberKind::EnumCase, $class, $case), array_keys($project->cases[$class]));
        }

        $below = true;
        if (MemberKind::Method === $kind && $source->symbol instanceof MemberIdentifier) {
            $from = strtolower($source->symbol->class);
            // `parent::name()` runs the parent's; `new X` builds an X, but `new static` may build one below.
            $below = '__construct' === $name
                ? $from === $class || $project->is($class, $from)
                : $from === $class || $name !== $source->symbol->member || !$project->is($from, $class) || $this->callsAnother($project, $from, $name);
        } elseif ('__construct' === $name) {
            $below = false;
        }

        return $project->reached($kind, $class, $name, $below);
    }

    /** Whether a method calls the one of the same name on another object, as a composite does, and not only on its parent. */
    private function callsAnother(Project $project, string $class, string $method): bool
    {
        $location = ($project->methods[$class][$method] ?? null)?->location;

        return null !== $location && 1 === preg_match('/(?:->|\$\w+\s*::|\bstatic\s*::)\s*'.$method.'\b|([\'"])'.$method.'\1/i', Source::text($location));
    }

    /**
     * @param array<string, Member> $members
     *
     * @return string|null the method the reference is in; null for code that always counts as used: outside classes, in an attribute, in a method PHP calls
     */
    private function source(ReferenceOrigin $origin, array $members): ?string
    {
        $symbol = $origin->symbol;
        if (!$symbol instanceof MemberIdentifier) {
            return null;
        }
        $key = Member::keyOf(MemberKind::Method, strtolower($symbol->class), $symbol->member);

        return isset($members[$key]) ? $key : null;
    }

    /**
     * What the hooks on calls found.
     *
     * @param array<string, Member> $members
     *
     * @return iterable<array{string|null, string, string}> the method the access is in, the member it may reach, the file
     */
    private function accesses(Project $project, array $members, Roots $roots, ProjectAnalysis $analysis): iterable
    {
        $named = [];
        foreach ($members as $key => $member) {
            $named[$member->kind->value.' '.strtolower($member->name)][] = $key;
        }

        foreach ([...Accesses::all($analysis->references), ...(new SourceScan($this->settings->ignoreMixed))->accesses($analysis)] as [$access, $subject, $kind, $file, $offset]) {
            if (Accesses::TEMPLATE === $access) {
                Twig::markObject($roots, $subject);
            } elseif (Accesses::FORM === $access) {
                Symfony::markFormData($roots, $subject);
            } elseif (null !== $kind) {
                $kinds = MemberKind::Constant === $kind ? [MemberKind::Constant, MemberKind::EnumCase] : [$kind];
                $source = $project->methodAt($file, $offset);
                foreach ($kinds as $each) {
                    $targets = Accesses::UNTYPED === $access
                        ? $named[$each->value.' '.strtolower($subject)] ?? []
                        : array_merge(...array_map(fn (string $class): array => $this->ofClass($project, $each, $class), $project->named($subject, $source)));
                    foreach ($targets as $target) {
                        yield [$source, $target, $file];
                    }
                }
            }
        }
    }

    /**
     * @param string $subject a class, or `Class::member`
     *
     * @return list<string> member keys
     */
    private function ofClass(Project $project, MemberKind $kind, string $subject): array
    {
        $parts = explode('::', $subject, 2);
        $class = strtolower($parts[0]);
        if (isset($parts[1])) {
            return $project->reached($kind, $class, $parts[1]);
        }

        return array_merge(...array_map(static fn (string $member): array => $project->reached($kind, $class, $member), array_keys($project->all($kind, $class))));
    }

    /** A controller's method with `#[Template]` returns the template's parameters. */
    private function markTemplates(Roots $roots, ProjectAnalysis $analysis): void
    {
        $files = [];
        foreach ($roots->project->methods as $methods) {
            foreach ($methods as $method) {
                if ($roots->has($method->attributes, ['Symfony\Bridge\Twig\Attribute\Template', 'Sensio\Bundle\FrameworkExtraBundle\Configuration\Template'])) {
                    $files[(string) $method->location->file] = true;
                }
            }
        }
        foreach (array_keys($files) as $file) {
            foreach ($analysis->getFile($file)?->getInferredReturnTypes() ?? [] as $type) {
                foreach (Types::classes($type) as $class) {
                    Twig::markObject($roots, $class);
                }
            }
        }
    }

    /**
     * A dead member with those only it leads to, unless each is to be reported on its own.
     *
     * @param array<string, Member>              $dead
     * @param array<string, array<string, true>> $graph
     *
     * @return array<string, list<string>>
     */
    private function groups(array $dead, array $graph): array
    {
        if ($this->settings->separate) {
            return array_map(static fn (): array => [], $dead);
        }

        ksort($dead);
        $used = [];
        foreach (array_intersect_key($graph, $dead) as $source => $targets) {
            foreach (array_keys($targets) as $target) {
                if ($source !== $target) {
                    $used[$target] = true;
                }
            }
        }
        $groups = $grouped = [];
        // Those nothing uses first; what is left then is in a cycle, which its first member stands for.
        foreach ([...array_keys(array_diff_key($dead, $used)), ...array_keys($dead)] as $key) {
            if (isset($grouped[$key])) {
                continue;
            }
            $groups[$key] = [];
            $grouped[$key] = true;
            $queue = array_keys($graph[$key] ?? []);
            while (null !== $target = array_shift($queue)) {
                if (isset($dead[$target]) && !isset($grouped[$target])) {
                    $grouped[$target] = true;
                    $groups[$key][] = $target;
                    array_push($queue, ...array_keys($graph[$target] ?? []));
                }
            }
        }

        return $groups;
    }
}
