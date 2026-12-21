<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Arkitect;

use PHPUnit\Framework\TestCase;

/**
 * Runs `mago-migrate phparkitect --output=mago.toml`, then Mago from the directory of the
 * mago.toml, as a project would.
 */
final class CommandTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../Fixtures/phparkitect';

    /** @var list<string> */
    private array $projects = [];

    /** What the last migration printed. */
    private string $output = '';

    protected function tearDown(): void
    {
        foreach ($this->projects as $project) {
            exec('rm -rf '.escapeshellarg($project));
        }
    }

    public function testAMagoTomlOutsideTheConfigurationsDirectoryChecksTheSameCode(): void
    {
        $beside = $this->project('.');
        $above = $this->project('config');

        $toml = (string) file_get_contents($above.'/mago.toml');
        self::assertStringContainsString('paths = ["src"]', $toml);
        self::assertStringContainsString('excludes = ["src/Generated/**"]', $toml);
        self::assertStringContainsString('baseline = "mago-guard-baseline.toml"', $toml);
        self::assertFileExists($above.'/mago-guard-baseline.toml');

        foreach (['guard', 'analyze'] as $command) {
            $issues = $this->issues($beside, $command);
            self::assertNotSame([], $issues, $command);
            self::assertSame($issues, $this->issues($above, $command), $command);
        }
        self::assertContains('mago-migrate-phparkitect/phparkitect-rule', array_map(static fn (string $issue): string => explode(' ', $issue)[0], $this->issues($above, 'analyze')));
    }

    public function testAGuardBaselineNamingFilesByAbsolutePathIsWarnedOf(): void
    {
        $project = $this->project('config');
        self::assertStringNotContainsString('Warning', $this->output);

        // The mago.toml beside the configuration: the code is outside its directory.
        exec(\sprintf('php %s phparkitect %s --output=%s 2>&1 >/dev/null', escapeshellarg(__DIR__.'/../../bin/mago-migrate'), escapeshellarg($project.'/config/phparkitect.php'), escapeshellarg($project.'/config/mago.toml')), $lines, $status);

        self::assertSame(0, $status, implode("\n", $lines));
        self::assertContains(\sprintf('Warning: The guard baseline names 2 files outside %s/config by absolute path, as Mago keys them: it matches in this checkout only. Put the mago.toml in a directory holding the code, such as the project root, then migrate again.', realpath($project)), $lines);
        self::assertStringContainsString('file = "'.realpath($project).'/src/', (string) file_get_contents($project.'/config/mago-guard-baseline.toml'));
    }

    /**
     * A copy of the fixture's code with its baselined configuration in the given directory,
     * migrated to a mago.toml at its root.
     */
    private function project(string $directory): string
    {
        $project = sys_get_temp_dir().'/mago-migrate-arkitect-command-'.bin2hex(random_bytes(4));
        $this->projects[] = $project;
        mkdir($project.'/'.$directory.'/', recursive: true);
        mkdir($project.'/vendor/bin', recursive: true);
        exec(\sprintf('cp -r %s %s', escapeshellarg(self::FIXTURES.'/src'), escapeshellarg($project.'/src')));
        $source = '.' === $directory ? "__DIR__.'/src'" : "__DIR__.'/../src'";
        file_put_contents($project.'/'.$directory.'/phparkitect.php', str_replace("__DIR__.'/src'", $source, (string) file_get_contents(self::FIXTURES.'/phparkitect.php')));
        copy(self::FIXTURES.'/baselined/phparkitect-baseline.json', $project.'/'.$directory.'/phparkitect-baseline.json');
        symlink((string) realpath(__DIR__.'/../../bin/phparkitect-extension'), $project.'/vendor/bin/phparkitect-extension');

        exec(\sprintf('php %s phparkitect %s --output=%s 2>&1', escapeshellarg(__DIR__.'/../../bin/mago-migrate'), escapeshellarg($project.'/'.$directory.'/phparkitect.php'), escapeshellarg($project.'/mago.toml')), $lines, $status);
        self::assertSame(0, $status, implode("\n", $lines));
        $this->output = implode("\n", $lines);

        return $project;
    }

    /**
     * @return list<string> code, file from the project's root and line of each issue, sorted
     */
    private function issues(string $project, string $command): array
    {
        exec(\sprintf('cd %s && %s --no-version-check --colors never %s --reporting-format json 2>/dev/null', escapeshellarg($project), escapeshellarg((string) realpath(__DIR__.'/../../vendor/bin/mago')), $command), $lines);
        /** @var array{issues: list<array{code: string, annotations: list<array{span: array{file_id: array{path: string}, start: array{line: int}}}>}>} $report */
        $report = json_decode(implode("\n", $lines), true, flags: \JSON_THROW_ON_ERROR);
        $issues = [];
        foreach ($report['issues'] as $issue) {
            $span = $issue['annotations'][0]['span'];
            $issues[] = $issue['code'].' '.str_replace(realpath($project).'/', '', $span['file_id']['path']).':'.$span['start']['line'];
        }
        sort($issues);

        return $issues;
    }
}
