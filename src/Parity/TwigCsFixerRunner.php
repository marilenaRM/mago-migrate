<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

use MagoMigrate\TwigCsFixer\Rule;

final readonly class TwigCsFixerRunner
{
    public function __construct(
        private string $binary,
        private ProcessRunner $process = new ProcessRunner(),
    ) {
    }

    /**
     * @param string|null  $config    the configuration file; null for the directory's own, or the defaults
     * @param string       $directory where Twig-CS-Fixer runs
     * @param list<string> $files     the templates to check, absolute
     * @param list<string> $ignored   classes of rules to run without: a report only has the short name of a rule
     */
    public function run(?string $config, string $directory, array $files, array $ignored = []): SourceRun
    {
        if ([] === $ignored) {
            return $this->lint($config, $directory, $files);
        }

        foreach (['.twig-cs-fixer.php', '.twig-cs-fixer.dist.php'] as $default) {
            $config ??= is_file($directory.'/'.$default) ? $directory.'/'.$default : null;
        }
        $wrapper = sys_get_temp_dir().'/mago-migrate-'.bin2hex(random_bytes(6)).'.php';
        file_put_contents($wrapper, \sprintf(
            "<?php\n\n\$config = (static fn () => require %s)();\nforeach (%s as \$rule) {\n    \$config->getRuleset()->removeRule(\$rule);\n}\n\nreturn \$config;\n",
            var_export($config, true),
            var_export($ignored, true),
        ));
        try {
            return $this->lint($wrapper, $directory, $files);
        } finally {
            unlink($wrapper);
        }
    }

    /**
     * @param list<string> $files
     */
    private function lint(?string $config, string $directory, array $files): SourceRun
    {
        $findings = [];
        $aborted = [];
        // By batches: a command line has a maximum length.
        foreach (array_chunk($files, 500) as $batch) {
            $output = $this->process->run(
                [\PHP_BINARY, '-d', 'memory_limit=-1', $this->binary, 'lint', '--no-cache', '--no-ansi', '--no-interaction', '--report=checkstyle', ...(null === $config ? [] : ['--config='.$config]), '--', ...$batch],
                $directory,
                [0, 1],
            );
            $start = strpos($output, '<?xml');
            $end = strrpos($output, '</checkstyle>');
            $document = new \DOMDocument();
            if (false === $start || false === $end || !$document->loadXML(substr($output, $start, $end + \strlen('</checkstyle>') - $start))) {
                throw new \RuntimeException("Twig-CS-Fixer printed no report:\n".$output);
            }

            // The report has real paths: a link and its target are there under one name.
            $links = [];
            foreach ($batch as $path) {
                $links[realpath($path) ?: $path][] = $path;
            }
            foreach ($document->getElementsByTagName('file') as $element) {
                $file = $element->getAttribute('name');
                $file = str_starts_with($file, '/') ? $file : $directory.'/'.$file;
                $file = realpath($file) ?: $file;
                $path = $file;
                if ([] !== ($links[$file] ?? [])) {
                    $path = array_shift($links[$file]);
                }
                foreach ($element->getElementsByTagName('error') as $error) {
                    if ('fatal' === $error->getAttribute('severity')) {
                        $aborted[$path] = 'Twig-CS-Fixer cannot read them: '.rtrim($error->getAttribute('message'), '.');

                        continue;
                    }
                    // A rule on file names gives no line.
                    $findings[] = new Finding($path, (int) $error->getAttribute('line'), Rule::shortName($error->getAttribute('source')), $error->getAttribute('message'));
                }
            }
        }
        usort($findings, static fn (Finding $a, Finding $b): int => [$a->file, $a->line, $a->check] <=> [$b->file, $b->line, $b->check]);

        return new SourceRun($files, $findings, $aborted);
    }
}
