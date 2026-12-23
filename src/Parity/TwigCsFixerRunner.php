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
     */
    public function run(?string $config, string $directory, array $files): SourceRun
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

            foreach ($document->getElementsByTagName('error') as $error) {
                $file = $error->parentNode instanceof \DOMElement ? $error->parentNode->getAttribute('name') : '';
                $path = str_starts_with($file, '/') ? $file : $directory.'/'.$file;
                $path = realpath($path) ?: $path;
                if ('fatal' === $error->getAttribute('severity')) {
                    $aborted[$path] = 'Twig-CS-Fixer cannot read them: '.rtrim($error->getAttribute('message'), '.');

                    continue;
                }
                // A rule on file names gives no line.
                $findings[] = new Finding($path, (int) $error->getAttribute('line'), Rule::shortName($error->getAttribute('source')), $error->getAttribute('message'));
            }
        }
        usort($findings, static fn (Finding $a, Finding $b): int => [$a->file, $a->line, $a->check] <=> [$b->file, $b->line, $b->check]);

        return new SourceRun($files, $findings, $aborted);
    }
}
