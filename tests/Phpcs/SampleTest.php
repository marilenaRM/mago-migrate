<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Phpcs;

use MagoMigrate\Mago\ConfigWriter;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Parity\MagoRunner;
use MagoMigrate\Parity\PhpcsRunner;
use MagoMigrate\Parity\ProcessRunner;
use MagoMigrate\Phpcs\PhpcsMigrator;
use MagoMigrate\Phpcs\Ruleset;
use MagoMigrate\Phpcs\RulesetReader;
use MagoMigrate\Phpcs\Sniff;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every status of the mapping checked on code, with PHP_CodeSniffer itself: see samples.php.
 */
final class SampleTest extends TestCase
{
    private const string ROOT = __DIR__.'/../..';

    /** @var array<string, Status> */
    private static array $statuses = [];

    /** @var array<string, bool> sample => whether Mago does what the sniff asks */
    private static array $agrees = [];

    /** @var array<string, string> sample => what each tool says */
    private static array $details = [];

    /**
     * Both tools read every sample at once: starting PHP_CodeSniffer takes longer than running it.
     */
    public static function setUpBeforeClass(): void
    {
        $phpcs = self::ROOT.'/vendor/bin/phpcs';
        $mago = self::ROOT.'/vendor/bin/mago';
        $directory = sys_get_temp_dir().'/mago-migrate-phpcs-'.bin2hex(random_bytes(6));
        $reader = new RulesetReader($phpcs);
        $psr12 = $reader->read('PSR12');
        $migrator = new PhpcsMigrator($reader);
        $samples = self::samples();

        $others = array_filter(array_keys($samples), static fn (string $code): bool => !$psr12->has($code));
        mkdir($directory.'/psr12', 0o777, true);
        mkdir($directory.'/other');
        file_put_contents($directory.'/ruleset.xml', '<?xml version="1.0"?><ruleset name="other">'.implode('', array_map(static fn (string $code): string => '<rule ref="'.$code.'"/>', $others)).'</ruleset>');
        $other = $reader->read($directory.'/ruleset.xml');

        $sniffs = [];
        foreach ($samples as $code => $kinds) {
            $sniffs[$code] = $psr12->get($code) ?? $other->get($code) ?? throw new \LogicException($code.' is not a sniff.');
            foreach ($kinds as $kind => $sample) {
                $path = $directory.'/'.($psr12->has($code) ? 'psr12' : 'other').'/sample-'.$code.'/'.$kind;
                mkdir($path, 0o777, true);
                file_put_contents($path.'/Sample.php', $sample);
            }
        }

        $runner = new PhpcsRunner($phpcs);
        $run = static function () use ($runner, $directory): array {
            $lines = [];
            foreach (['psr12' => 'PSR12', 'other' => $directory.'/ruleset.xml'] as $set => $standard) {
                foreach ($runner->run($standard, $directory.'/'.$set, ['.'])->findings as $finding) {
                    // …/sample-<code>/<kind>/Sample.php: PHP_CodeSniffer would take a directory named after a sniff for it.
                    [, $kind, $name] = array_reverse(explode('/', $finding->file));
                    if ('sample-'.$finding->check === $name) {
                        $lines[$finding->check.' '.$kind][] = $finding->line;
                    }
                }
            }

            return array_map(static fn (array $found): array => array_values(array_unique($found)), $lines);
        };

        $before = $run();
        $reported = [];
        $formatted = [];
        $process = new ProcessRunner();
        foreach ($samples as $code => $kinds) {
            $migration = $migrator->fromRuleset(new Ruleset('sample', [$sniffs[$code]], warnings: true));
            $translation = $migration->translations[0];
            self::$statuses[$code] = $translation->status;
            // A sniff Mago has nothing for: the PSR-12 formatting must leave the finding.
            if (Status::Missing === $translation->status) {
                $migration = $migrator->fromRuleset(new Ruleset('sample', [new Sniff('PSR2.Files.EndFileNewline')]));
            }
            foreach (array_keys($kinds) as $kind) {
                $path = $directory.'/'.($psr12->has($code) ? 'psr12' : 'other').'/sample-'.$code.'/'.$kind;
                file_put_contents($path.'/mago.toml', (new ConfigWriter())->write($migration->withPaths(['.'])));
                if ([] !== $translation->lintRules) {
                    $reported[$code.' '.$kind] = array_values(array_unique(array_map(static fn ($finding): int => $finding->line, (new MagoRunner($mago))->lintIssues($path.'/mago.toml', $path, array_keys($translation->lintRules)))));
                } else {
                    $process->run([$mago, '--workspace', $path, '--config', $path.'/mago.toml', '--no-version-check', 'fmt'], $path);
                    $formatted[] = $code.' '.$kind;
                }
            }
        }
        $after = $run();

        foreach ($samples as $code => $kinds) {
            foreach (array_keys($kinds) as $kind) {
                $name = $code.' '.$kind;
                $phpcsLines = $before[$name] ?? [];
                $magoLines = $reported[$name] ?? [];
                sort($phpcsLines);
                sort($magoLines);
                self::$agrees[$name] = \in_array($name, $formatted, true) ? !isset($after[$name]) : $phpcsLines === $magoLines;
                self::$details[$name] = json_encode(['PHP_CodeSniffer' => $phpcsLines, 'Mago' => $magoLines, 'left after mago fmt' => $after[$name] ?? []], \JSON_THROW_ON_ERROR);
                // `differs` may be code only Mago reports, or a finding its formatting brings in.
                if ([] === $phpcsLines && !('differs' === $kind && [] !== [...$magoLines, ...$after[$name] ?? []])) {
                    self::$agrees[$name] = 'differs' === $kind;
                    self::$details[$name] .= ' the sniff does not report the sample';
                }
            }
        }

        $process->run(['rm', '-r', $directory], sys_get_temp_dir());
    }

    /**
     * @return array<string, array<string, string>>
     */
    private static function samples(): array
    {
        /** @var array<string, array<string, string>> $samples */
        $samples = require self::ROOT.'/tests/Fixtures/phpcs/samples.php';

        return $samples;
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function sniffs(): iterable
    {
        foreach (self::samples() as $code => $kinds) {
            yield $code => [$code, $kinds];
        }
    }

    /**
     * @param array<string, string> $kinds
     */
    #[DataProvider('sniffs')]
    public function testTheStatusHolds(string $code, array $kinds): void
    {
        self::assertSame(
            isset($kinds['differs']),
            Status::Equivalent !== self::$statuses[$code] && !\in_array($code, self::WITHOUT_DIFFERENCE, true),
            \sprintf('%s is %s: `differs` is for the others.', $code, self::$statuses[$code]->value),
        );
        if (isset($kinds['same'])) {
            self::assertNotSame(Status::Missing, self::$statuses[$code]);
            self::assertTrue(self::$agrees[$code.' same'], self::$details[$code.' same']);
        }
        if (isset($kinds['differs'])) {
            self::assertFalse(self::$agrees[$code.' differs'], self::$details[$code.' differs']);
        }
    }

    /** Approximate for an option, a PHP version or a template the samples do not show. */
    private const array WITHOUT_DIFFERENCE = [
        'Generic.WhiteSpace.ScopeIndent',
        'PSR12.ControlStructures.BooleanOperatorPlacement',
        'PSR12.Keywords.ShortFormTypeKeywords',
        'Squiz.WhiteSpace.ControlStructureSpacing',
    ];

    public function testEveryEquivalentAndEveryPsr12SniffHasASample(): void
    {
        $reader = new RulesetReader(self::ROOT.'/vendor/bin/phpcs');
        $samples = self::samples();
        $psr12 = array_map(static fn (Sniff $sniff): string => $sniff->code, $reader->read('PSR12')->sniffs);
        self::assertSame([], array_diff($psr12, array_keys($samples)));

        $migrator = new PhpcsMigrator($reader);
        foreach (['PSR2', 'PEAR', 'Squiz', 'Zend', 'SlevomatCodingStandard', self::ROOT.'/tests/Fixtures/phpcs/generic.xml'] as $standard) {
            foreach ($migrator->migrate($standard)->withStatus(Status::Equivalent) as $translation) {
                self::assertArrayHasKey($translation->sourceRule, $samples);
            }
        }
    }
}
