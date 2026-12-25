<?php

declare(strict_types=1);

namespace MagoMigrate\PhpInsights;

use MagoMigrate\CsFixer\Rules;
use MagoMigrate\Extension\PhpInsightsExtension;
use MagoMigrate\Mapping\Combiner;
use MagoMigrate\Mapping\FileScope;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Phpcs\PhpcsMigrator;
use MagoMigrate\Phpcs\Ruleset;
use MagoMigrate\Phpcs\Sniff;

final readonly class PhpInsightsMigrator
{
    public const string EXTENSION_HOST = 'phpinsights';

    public function __construct(private PhpInsightsMapping $mapping = new PhpInsightsMapping())
    {
    }

    /**
     * @param string       $source    the configuration's name, for the report
     * @param string       $workspace where Mago runs: the paths are written relative to it
     * @param list<string> $includes
     * @param string       $extension the PHP Insights extension worker, as Mago starts it from the configuration's directory
     */
    public function migrate(Config $config, string $source, string $workspace, array $includes = [], ?string $phpVersion = null, string $extension = 'vendor/bin/phpinsights-extension'): Migration
    {
        $workspace = realpath($workspace) ?: $workspace;
        $ruleset = new Ruleset($source, array_values(array_filter(array_map(static fn (Insight $insight): ?Sniff => $insight->sniff, $config->insights))));
        $rules = new Rules($source, array_merge(...array_map(static fn (Insight $insight): array => $insight->fixers, $config->insights)), true, $config->indent);

        $unsupported = [];
        $translations = [];
        $scopes = [];
        $ignored = [];
        foreach ($config->insights as $insight) {
            $reason = null === $insight->sniff ? null : PhpcsMigrator::unsupported($insight->sniff);
            $translation = null === $reason ? $this->mapping->translate($insight, $ruleset, $rules) : null;
            if (null === $translation) {
                $reason ??= $insight->class;
                $unsupported[$reason] = $reason;

                continue;
            }
            $translations[] = $translation;
            // A file that exists is that file only, however it is written; anything else is text to look for.
            $excludes = [];
            $globs = [];
            foreach ($insight->excludes as $text) {
                $path = str_starts_with($text, '/') ? $text : $workspace.'/'.$text;
                if (is_file($path)) {
                    $path = realpath($path) ?: $path;
                    $globs[] = str_starts_with($path, $workspace.'/') ? substr($path, \strlen($workspace) + 1) : $path;
                } elseif (PathText::isIgnored($text, $workspace)) {
                    $ignored[$text] = $text;

                    continue;
                } else {
                    $globs[] = PathText::toGlob($text);
                }
                $excludes[] = $text;
            }
            $scopes[] = new FileScope($excludes, $globs);
        }

        $texts = [];
        foreach ($config->excludes as $text) {
            if (PathText::isIgnored($text, $workspace)) {
                $ignored[$text] = $text;

                continue;
            }
            null === PathText::toGlob($text) ? $unsupported[] = \sprintf('The exclusion of `%s`: a regular expression Mago\'s globs cannot say.', $text) : $texts[] = $text;
        }
        $paths = array_map(static fn (string $path): string => match (true) {
            $path === $workspace => '.',
            str_starts_with($path, $workspace.'/') => substr($path, \strlen($workspace) + 1),
            default => $path,
        }, $config->paths);
        // A file named as a path is checked whatever the exclusions.
        $directories = array_values(array_filter($paths, static fn (string $path): bool => !is_file($workspace.'/'.$path) && !is_file($path)));

        $translations = Combiner::combine($translations, $scopes);
        $rulesToRun = PhpInsightsExtension::environment($config->insights);
        $formats = [] !== array_filter($translations, static fn (Translation $translation): bool => Status::Missing !== $translation->status && [] === $translation->magoCodes());

        return new Migration(
            'PHP Insights configuration '.$source,
            $translations,
            array_values($unsupported),
            PathText::excludes($texts, $directories),
            $paths,
            $includes,
            null === $rulesToRun ? [] : [self::EXTENSION_HOST => ['command' => ['php', $extension], 'environment' => [PhpInsightsExtension::RULES_VARIABLE => $rulesToRun]]],
            $formats ? PhpcsMigrator::formatterDefaults() : [],
            $phpVersion,
            [
                'Mago gives no score for quality, complexity, architecture or style. '.([] === $config->requirements
                    ? 'A build fails on issues instead.'
                    : \sprintf('The requirements (%s) are not migrated: a build fails on issues instead, and a baseline accepts those there are today.', implode(', ', array_map(static fn (string $name, int|string $value): string => '`'.$name.'` '.(\is_int($value) ? $value : var_export($value, true)), array_keys($config->requirements), $config->requirements)))),
                PhpcsMigrator::SUPPRESSIONS,
                ...([] === $ignored ? [] : [\sprintf('PHP Insights excludes nothing for %s, and neither does Mago: it looks for this text in paths relative to the directories it checks. Write `src/Foo`, not `./src/Foo` or an absolute path.', '`'.implode('`, `', $ignored).'`')]),
            ],
        );
    }
}
