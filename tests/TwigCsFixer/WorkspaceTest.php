<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\TwigCsFixer;

use MagoMigrate\Mapping\Migration;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\ProcessRunner;
use MagoMigrate\Parity\SourceParity;
use MagoMigrate\Parity\TwigCsFixerParityChecker;
use MagoMigrate\Parity\TwigCsFixerRunner;
use MagoMigrate\TwigCsFixer\ConfigReader;
use MagoMigrate\TwigCsFixer\TwigCsFixerMigrator;
use PHPUnit\Framework\TestCase;

/**
 * What a finder selects, on projects written for each test, and where the command looks for them.
 */
final class WorkspaceTest extends TestCase
{
    private const string VENDOR = __DIR__.'/../../vendor';

    private string $directory;

    protected function setUp(): void
    {
        $directory = sys_get_temp_dir().'/mago-migrate-workspace-'.bin2hex(random_bytes(6));
        mkdir($directory.'/project/templates/emails', 0o777, true);
        $this->directory = (string) realpath($directory);
        $this->write('project/templates/a.html.twig');
    }

    protected function tearDown(): void
    {
        (new ProcessRunner())->run(['rm', '-r', $this->directory], sys_get_temp_dir());
    }

    private function write(string $file, string $content = "{{a}}{{ \"b\" }}\n"): void
    {
        if (!is_dir(\dirname($this->directory.'/'.$file))) {
            mkdir(\dirname($this->directory.'/'.$file), 0o777, true);
        }
        file_put_contents($this->directory.'/'.$file, $content);
    }

    private function configure(string $finder, string $file = 'project/.twig-cs-fixer.php'): void
    {
        $this->write($file, '<?php return (new TwigCsFixer\Config\Config())->setFinder((new TwigCsFixer\File\Finder())'.$finder.');');
    }

    private function migrate(): Migration
    {
        $config = (new ConfigReader(self::VENDOR.'/bin/twig-cs-fixer'))->read(null, $this->directory.'/project');

        return (new TwigCsFixerMigrator())->migrate($config, 'sample', $this->directory.'/project');
    }

    private function parity(): SourceParity
    {
        $config = (new ConfigReader(self::VENDOR.'/bin/twig-cs-fixer'))->read(null, $this->directory.'/project');

        return (new TwigCsFixerParityChecker(new TwigCsFixerRunner(self::VENDOR.'/bin/twig-cs-fixer'), self::VENDOR.'/bin/mago'))
            ->check($this->migrate(), $config, null, $this->directory.'/project');
    }

    /**
     * @param list<string> $arguments
     */
    private function command(array $arguments): string
    {
        return (new ProcessRunner())->run([\PHP_BINARY, __DIR__.'/../../bin/mago-migrate', ...$arguments, '--twig-cs-fixer='.realpath(self::VENDOR.'/bin').'/twig-cs-fixer'], $this->directory.'/project');
    }

    public function testAppendedTemplatesAreInThePaths(): void
    {
        $this->write('project/extra/b.html.twig');
        $this->configure("->in('templates')->append(['extra/b.html.twig', 'templates/a.html.twig'])");
        self::assertSame(['templates', 'extra/b.html.twig'], $this->migrate()->paths);

        $this->configure("->append(['extra/b.html.twig'])");
        self::assertSame(['extra/b.html.twig'], $this->migrate()->paths);
    }

    public function testOnlyADirectoryTheFinderDoesNotEnterIsExcludedWhole(): void
    {
        $this->write('project/templates/emails/x.txt.twig');
        $this->write('project/templates/old/deep/y.html.twig');
        $this->configure("->in('templates')->exclude('old')->notName('*.txt.twig')");
        $migration = $this->migrate();

        self::assertSame(['templates/emails/x.txt.twig', 'templates/old/**'], $migration->excludes);
        self::assertStringContainsString('leaves out 1 templates one by one', implode("\n", $migration->differences));
    }

    public function testALinkedDirectoryIsExcludedUnlessTheFinderFollowsLinks(): void
    {
        $this->write('shared/z.html.twig');
        symlink('../../shared', $this->directory.'/project/templates/link');
        $this->configure("->in('templates')");
        self::assertSame(['templates/link/**'], $this->migrate()->excludes);
        self::assertSame(1, $this->parity()->files);

        $this->configure("->in('templates')->followLinks()");
        self::assertSame([], $this->migrate()->excludes);
        self::assertSame(['templates/a.html.twig', 'templates/link/z.html.twig'], $this->parity()->changedFiles);
    }

    public function testALinkedTemplateIsComparedUnderItsOwnName(): void
    {
        $this->write('shared/z.html.twig');
        symlink('../../shared/z.html.twig', $this->directory.'/project/templates/z.html.twig');
        symlink('a.html.twig', $this->directory.'/project/templates/b.html.twig');
        $this->configure("->in('templates')");
        $parity = $this->parity();

        self::assertSame(['templates/a.html.twig', 'templates/b.html.twig', 'templates/z.html.twig'], $parity->changedFiles);
        self::assertSame([6, []], $parity->formatted['DelimiterSpacingRule']);
        self::assertCount(1, $parity->comparisons);
        self::assertTrue($parity->comparisons[0]->isIdentical());
        self::assertCount(3, $parity->comparisons[0]->matched);
    }

    public function testACustomRuleIsNotTakenForTheBuiltInOneOfThatName(): void
    {
        $this->write('project/templates/c.html.twig', "{{ c }}\n");
        $this->write('project/.twig-cs-fixer.php', <<<'PHP'
            <?php
            namespace App {
                final class SingleQuoteRule extends \TwigCsFixer\Rules\AbstractRule
                {
                    protected function process(int $tokenIndex, \TwigCsFixer\Token\Tokens $tokens): void
                    {
                        0 === $tokenIndex && $this->addError('Custom.', $tokens->get($tokenIndex));
                    }
                }
            }
            namespace {
                $ruleset = (new TwigCsFixer\Ruleset\Ruleset())->addRule(new App\SingleQuoteRule())->addRule(new TwigCsFixer\Rules\Literal\SingleQuoteRule());

                return (new TwigCsFixer\Config\Config())->allowNonFixableRules()->setRuleset($ruleset)->setFinder((new TwigCsFixer\File\Finder())->in('templates'));
            }
            PHP);
        $parity = $this->parity();

        self::assertCount(1, $parity->comparisons);
        self::assertSame([], array_map(static fn (Finding $finding): string => $finding->message, $parity->comparisons[0]->sourceOnly));
        self::assertCount(1, $parity->comparisons[0]->matched);
        self::assertSame(['App\SingleQuoteRule'], $this->migrate()->unsupported);
        self::assertStringContainsString('leaves `App\SingleQuoteRule` out', implode("\n", $this->migrate()->differences));
    }

    public function testAConfigurationInASubdirectoryIsReadFromTheCurrentOne(): void
    {
        $this->configure("->in('templates')", 'project/tools/twig.php');
        self::assertStringContainsString('paths = ["templates"]', $this->command(['twig-cs-fixer', 'tools/twig.php']));
        self::assertStringContainsString('on the 1 files', $this->command(['parity', 'twig-cs-fixer', 'tools/twig.php']));

        // With its default name, Twig-CS-Fixer runs next to it.
        $this->write('project/app/views/b.html.twig');
        $this->configure("->in('views')", 'project/app/.twig-cs-fixer.php');
        self::assertStringContainsString('paths = ["views"]', $this->command(['twig-cs-fixer', 'app/.twig-cs-fixer.php']));
    }

    public function testANamedDirectoryIsReadWhereverTheOutputIs(): void
    {
        $this->write('project/app/views/b.html.twig');
        $this->configure("->in('views')", 'project/app/.twig-cs-fixer.php');
        mkdir($this->directory.'/project/build');
        $this->command(['twig-cs-fixer', 'app', '--output=build/mago.toml']);
        self::assertStringContainsString('paths = ["'.$this->directory.'/project/app/views"]', (string) file_get_contents($this->directory.'/project/build/mago.toml'));

        $this->command(['twig-cs-fixer', 'app', '--output=mago.toml']);
        self::assertStringContainsString('paths = ["app/views"]', (string) file_get_contents($this->directory.'/project/mago.toml'));
        self::assertStringContainsString('on the 1 files', $this->command(['parity', 'twig-cs-fixer', 'app', '--workspace=.']));
    }
}
