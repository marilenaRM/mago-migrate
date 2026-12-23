<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\TwigCsFixer;

use MagoMigrate\Parity\ProcessRunner;
use MagoMigrate\Parity\TwigCsFixerParityChecker;
use MagoMigrate\Parity\TwigCsFixerRunner;
use MagoMigrate\TwigCsFixer\ConfigReader;
use MagoMigrate\TwigCsFixer\TwigCsFixerMigrator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Every status of the mapping checked on templates, with Twig-CS-Fixer itself: see samples.php.
 */
final class SampleTest extends TestCase
{
    private const string VENDOR = __DIR__.'/../../vendor';

    /**
     * @param array<string, string> $kinds
     */
    #[DataProvider('samples')]
    public function testTheStatusHolds(string $rule, string $status, array $kinds): void
    {
        self::assertSame('missing' === $status, [] === $kinds, $rule.' needs a sample, unless Mago has nothing for it.');
        self::assertFalse('equivalent' === $status && isset($kinds['differs']), $rule);

        $directory = sys_get_temp_dir().'/mago-migrate-twig-'.bin2hex(random_bytes(6));
        mkdir($directory);
        $directory = (string) realpath($directory);

        try {
            $config = $directory.'/.twig-cs-fixer.php';
            file_put_contents($config, '<?php return (new TwigCsFixer\Config\Config())->allowNonFixableRules()->setRuleset((new TwigCsFixer\Ruleset\Ruleset())->addRule(new TwigCsFixer\Rules\\'.$rule.'));');
            foreach (['a' => "a\n", ...$kinds] as $kind => $template) {
                mkdir($directory.'/'.$kind);
                file_put_contents($directory.'/'.$kind.'/sample.html.twig', $template);

                $read = (new ConfigReader(self::VENDOR.'/bin/twig-cs-fixer'))->read($config, $directory, [$kind]);
                $migration = (new TwigCsFixerMigrator())->migrate($read, 'sample', $directory);
                self::assertCount(1, $migration->translations);
                self::assertSame($status, $migration->translations[0]->status->value, $rule);
                self::assertSame('equivalent' !== $status, [] !== array_filter($migration->translations[0]->notes, static fn (string $note): bool => 'Mago reports it, without a fix.' !== $note), $rule.': the note tells the difference.');
                if ('a' === $kind) {
                    continue;
                }

                $parity = (new TwigCsFixerParityChecker(new TwigCsFixerRunner(self::VENDOR.'/bin/twig-cs-fixer'), self::VENDOR.'/bin/mago'))->check($migration, $read, $config, $directory);
                self::assertSame([], $parity->aborted, $rule);

                $reported = 0;
                $agrees = true;
                foreach ($parity->comparisons as $comparison) {
                    $reported += \count($comparison->matched) + \count($comparison->sourceOnly) + \count($comparison->magoOnly);
                    $agrees = $agrees && $comparison->isIdentical();
                }
                foreach ($parity->formatted as [$before, $after]) {
                    $reported += $before + \count($after);
                    $agrees = $agrees && [] === $after;
                }
                self::assertGreaterThan(0, $reported, $rule.': no tool reports the sample `'.$kind.'`.');
                self::assertSame('same' === $kind, $agrees, $rule.' '.$kind.': '.json_encode([$parity->comparisons, $parity->formatted], \JSON_THROW_ON_ERROR));
            }
        } finally {
            (new ProcessRunner())->run(['rm', '-r', $directory], sys_get_temp_dir());
        }
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>}>
     */
    public static function samples(): iterable
    {
        /** @var array<string, array{string, array<string, string>}> $samples */
        $samples = require __DIR__.'/../Fixtures/twig-cs-fixer/samples.php';
        foreach ($samples as $rule => [$status, $kinds]) {
            yield $rule => [$rule, $status, $kinds];
        }
    }

    public function testEveryRuleOfTwigCsFixerHasASample(): void
    {
        $rules = [];
        foreach ((new Finder())->files()->in(self::VENDOR.'/vincentlanglet/twig-cs-fixer/src/Rules')->name('*Rule.php')->notName('Abstract*') as $file) {
            $rules[] = $file->getBasename('.php');
        }
        $sampled = [];
        foreach (self::samples() as [$rule]) {
            $sampled[] = preg_replace('/^\w+\\\\(\w+)\(.*$/', '$1', $rule);
        }
        self::assertSame([], array_diff($rules, $sampled));
        self::assertCount(30, $rules);
    }
}
