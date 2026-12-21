<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\CsFixer;

use MagoMigrate\CsFixer\CsFixerMapping;
use MagoMigrate\CsFixer\CsFixerMigrator;
use MagoMigrate\CsFixer\Rules;
use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use PhpCsFixer\Fixer\ConfigurableFixerInterface;
use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\VersionSpecificCodeSampleInterface;
use PhpCsFixer\FixerFactory;
use PhpCsFixer\Tokenizer\Tokens;

/**
 * Checks a translation on the code samples PHP-CS-Fixer documents its fixers with.
 *
 * On a sample the fixer changes, Mago (the translation's lint fixes, then `mago fmt`) must
 * give the fixer's code, formatted by Mago, and leave the fixer nothing to do.
 */
final class SampleChecker
{
    /** As the migration report tells users to run `mago lint --fix`. */
    private const array FIX_FLAGS = ['--potentially-unsafe'];

    private readonly string $mago;
    private readonly string $directory;

    public function __construct(private readonly CsFixerMigrator $migrator = new CsFixerMigrator())
    {
        $binary = getenv('MAGO_MIGRATE_MAGO');
        $this->mago = \is_string($binary) && '' !== $binary ? $binary : \dirname(__DIR__, 2).'/vendor/bin/mago';
        $this->directory = sys_get_temp_dir().'/mago-migrate-samples-'.getmypid();
        if (!is_dir($this->directory)) {
            mkdir($this->directory);
        }
    }

    /**
     * @return array<string, FixerInterface>
     */
    public static function fixers(): array
    {
        $factory = new FixerFactory();
        $factory->registerBuiltInFixers();
        $fixers = [];
        foreach ($factory->getFixers() as $fixer) {
            $fixers[$fixer->getName()] = $fixer;
        }
        ksort($fixers);

        return $fixers;
    }

    /**
     * @return list<array{sample: int, configuration: array<string, mixed>, status: Status, ok: bool, onlyReported: bool, forkOnly: bool, reported: bool, mago: ?string, magoAfterFixer: ?string, fixer: string}>
     *                                                                                                                            one entry per sample the fixer changes and the mapping translates
     */
    public function check(FixerInterface $fixer): array
    {
        $results = [];
        foreach ($fixer->getDefinition()->getCodeSamples() as $index => $sample) {
            if ($sample instanceof VersionSpecificCodeSampleInterface && !$sample->isSuitableFor(\PHP_VERSION_ID)) {
                continue;
            }

            $configuration = $sample->getConfiguration() ?? [];
            $options = [];
            if ($fixer instanceof ConfigurableFixerInterface) {
                $fixer->configure($configuration);
                /** @var array<string, mixed> $options */
                $options = $fixer->getConfigurationDefinition()->resolve($configuration);
            }

            $code = $sample->getCode();
            $fixed = $this->fix($fixer, $code);
            if ($fixed === $code) {
                continue;
            }

            $migration = $this->migrator->fromRules(new Rules('sample', [$fixer->getName() => $options], true));
            $translation = $migration->translations[0];
            if (Status::Missing === $translation->status) {
                continue;
            }

            file_put_contents($this->directory.'/mago.toml', (new ConfigWriter())->write($migration));
            $mago = $this->mago($code, $translation);
            // Only formatted: a lint fix doing more than the fixer, such as removing the code, must show.
            $magoAfterFixer = $this->mago($fixed, $translation, lint: false);
            $fixerAfterMago = null === $mago ? '' : $this->fix($fixer, $mago);

            $results[] = [
                'sample' => $index,
                'onlyReported' => \in_array(CsFixerMapping::REPORTED, $translation->notes, true),
                'forkOnly' => \in_array(CsFixerMapping::FORK_ONLY, $translation->notes, true),
                'reported' => [] !== $translation->lintRules && $this->reports($code, $translation),
                'configuration' => $configuration,
                'status' => $translation->status,
                'ok' => null !== $mago && $this->same($mago, $magoAfterFixer, $translation) && $fixerAfterMago === $mago,
                'mago' => $mago,
                'magoAfterFixer' => $magoAfterFixer,
                'fixer' => $fixerAfterMago,
            ];
        }

        return $results;
    }

    private function reports(string $code, Translation $translation): bool
    {
        $file = $this->directory.'/Sample.php';
        file_put_contents($file, $code);
        $output = tempnam($this->directory, 'report-');
        $process = proc_open(
            [$this->mago, '--workspace', $this->directory, '--no-version-check', 'lint', '--reporting-format', 'json', '--only', implode(',', array_keys($translation->lintRules)), $file],
            [1 => ['file', $output, 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            $this->directory,
        );
        if (false === $process) {
            throw new \RuntimeException('Cannot start Mago.');
        }
        proc_close($process);
        $report = json_decode((string) file_get_contents($output), true);
        unlink($output);

        return \is_array($report) && \is_array($report['issues'] ?? null) && [] !== $report['issues'];
    }

    /**
     * A lint fix changes code, not layout: Mago keeps a blank line where the fixer left one.
     */
    private function same(string $mago, ?string $magoAfterFixer, Translation $translation): bool
    {
        if ([] === $translation->lintRules || null === $magoAfterFixer) {
            return $mago === $magoAfterFixer;
        }

        $collapse = static fn (string $code): string => (string) preg_replace('/\n\s*\n/', "\n", $code);

        return $collapse($mago) === $collapse($magoAfterFixer);
    }

    private function fix(FixerInterface $fixer, string $code): string
    {
        Tokens::clearCache();
        $tokens = Tokens::fromCode($code);
        if ($fixer->isCandidate($tokens)) {
            $fixer->fix(new \SplFileInfo($this->directory.'/Sample.php'), $tokens);
        }

        return $tokens->generateCode();
    }

    private function mago(string $code, Translation $translation, bool $lint = true): ?string
    {
        $file = $this->directory.'/Sample.php';
        file_put_contents($file, $code);
        $command = [$this->mago, '--workspace', $this->directory, '--no-version-check', '--colors', 'never'];

        if ($lint && [] !== $translation->lintRules) {
            $this->run([...$command, 'lint', '--fix', ...self::FIX_FLAGS, '--only', implode(',', array_keys($translation->lintRules)), $file]);
        }

        return 0 === $this->run([...$command, 'fmt', $file]) ? (string) file_get_contents($file) : null;
    }

    /**
     * @param list<string> $command
     */
    private function run(array $command): int
    {
        $process = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $this->directory);
        if (false === $process) {
            throw new \RuntimeException('Cannot start Mago.');
        }

        return proc_close($process);
    }
}
