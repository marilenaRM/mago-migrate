<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\Deptrac\Config;
use MagoMigrate\Deptrac\ConfigReader;
use MagoMigrate\Deptrac\LayerResolver;
use MagoMigrate\Deptrac\SkipBaseline;
use MagoMigrate\Deptrac\Symbol;
use MagoMigrate\Deptrac\SymbolScanner;
use MagoMigrate\Extension\Deptrac\DeptracLayers;
use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Translation;

/**
 * Runs Deptrac and `mago guard` with the migrated configuration and compares their
 * violations layer by layer: those on the classes of a layer, by file, line and class
 * depended on. Deptrac reports a use once per layer of the class using it, and an
 * inherited one once per subclass: each is counted once.
 */
final readonly class DeptracParityChecker
{
    /** Mago reports a `use` statement apart from the code using the class. */
    private const string USE_CODE = 'disallowed-use';

    private const string NO_LAYER = 'Layer (none)';

    public function __construct(
        private DeptracRunner $deptrac,
        private MagoRunner $mago,
        private ConfigWriter $writer = new ConfigWriter(),
        private ConfigReader $reader = new ConfigReader(),
        private SymbolScanner $scanner = new SymbolScanner(),
    ) {
    }

    /**
     * @return list<Comparison> one per layer, in the configuration's order; Mago findings on classes of no layer come last
     */
    public function check(Migration $migration, string $file): array
    {
        $config = $this->reader->read($file);
        $base = tempnam(sys_get_temp_dir(), 'mago-migrate-');
        $toml = $base.'.toml';
        try {
            if (null === $migration->guardBaseline) {
                $migration = (new SkipBaseline($this->mago, $this->writer, $this->reader, $this->scanner))->record($migration, $file, $base.'.baseline.toml');
            }
            // The mago.toml is a temporary file: the worker runs in the workspace, as Mago would start it next to the project's.
            $migration = $migration->withExtensionHosts(array_map(static fn (array $host): array => ['workingDirectory' => $config->baseDirectory] + $host, $migration->extensionHosts));
            file_put_contents($toml, $this->writer->write($migration));
            $deptracFindings = $this->deptrac->run($config->file, $config->baseDirectory, array_keys($config->layers));
            $magoFindings = $this->mago->guard($toml, $config->baseDirectory);
            $pluginFindings = [];
            if ([] !== $migration->extensionHosts) {
                foreach ($this->mago->analyzeIssues($toml, $config->baseDirectory, [DeptracLayers::ISSUE_CODE]) as $issue) {
                    $violation = DeptracRunner::violation($issue->message, array_keys($config->layers))
                        ?? throw new \RuntimeException(\sprintf('Unexpected plugin issue in %s: %s', $issue->file, $issue->message));
                    $pluginFindings[] = new Finding($issue->file, $issue->line, 'Layer '.$violation[1], $violation[0], $issue->endLine);
                }
            }
        } finally {
            @unlink($toml);
            @unlink($base.'.baseline.toml');
            @unlink($base);
        }

        if (!\in_array('use', $config->types, true)) {
            $magoFindings = array_values(array_filter($magoFindings, static fn (Finding $finding): bool => self::USE_CODE !== $finding->check));
        }
        $deptracFindings = $this->unique($deptracFindings);
        $magoFindings = $this->unique([...$this->label($magoFindings, $config), ...$pluginFindings]);

        $comparisons = [];
        foreach ($migration->translations as $translation) {
            $codes = $translation->magoCodes();
            $comparison = Comparison::of([$translation->sourceRule], [] === $codes ? [] : [$translation->sourceRule], $deptracFindings, $magoFindings);
            $comparisons[] = new Comparison($comparison->sourceRules, $codes, $comparison->matched, $comparison->sourceOnly, $comparison->magoOnly, $comparison->matchedMago);
        }
        $unlabelled = Comparison::of([], [self::NO_LAYER], [], $magoFindings);
        if ([] !== $unlabelled->magoOnly) {
            $comparisons[] = new Comparison(['(no layer)'], [Translation::GUARD], [], [], $unlabelled->magoOnly);
        }

        return $comparisons;
    }

    /**
     * Checks each Mago finding as the layer Deptrac would name: the layer of the class depended
     * on that a layer of the depending file's classes may not use.
     *
     * @param list<Finding> $findings
     *
     * @return list<Finding>
     */
    private function label(array $findings, Config $config): array
    {
        [$symbols] = $this->scanner->scan($config);
        $resolver = new LayerResolver($config);
        $byName = [];
        $byFile = [];
        foreach ($symbols as $symbol) {
            $byName[$symbol->name] = $symbol;
            $byFile[$symbol->file][] = $symbol;
        }

        $labelled = [];
        foreach ($findings as $finding) {
            $targets = array_keys($resolver->layersOf($byName[$finding->message] ?? new Symbol($finding->message)));
            $dependers = [];
            foreach ($byFile[$finding->file] ?? [] as $symbol) {
                $dependers = [...$dependers, ...array_keys($resolver->layersOf($symbol))];
            }
            $layers = array_values(array_filter($targets, static function (string $target) use ($dependers, $config): bool {
                foreach ($dependers as $depender) {
                    if ($depender !== $target && !\in_array($target, $config->allowedLayers($depender), true)) {
                        return true;
                    }
                }

                return false;
            }));
            foreach ([] === $layers ? [$targets[0] ?? null] : $layers as $layer) {
                $labelled[] = new Finding($finding->file, $finding->line, null === $layer ? self::NO_LAYER : 'Layer '.$layer, $finding->message, $finding->endLine);
            }
        }

        return $labelled;
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<Finding>
     */
    private function unique(array $findings): array
    {
        $unique = [];
        foreach ($findings as $finding) {
            $unique[$finding->location().'|'.$finding->check.'|'.$finding->message] ??= $finding;
        }

        return array_values($unique);
    }
}
