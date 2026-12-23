<?php

declare(strict_types=1);

namespace MagoMigrate\TwigCsFixer;

use MagoMigrate\CsFixer\CsFixerMigrator;
use MagoMigrate\Mago\TwigVersion;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

final readonly class TwigCsFixerMigrator
{
    /** Rules that take a list of names: added twice, both lists apply. */
    private const array LISTS = ['ForbiddenBlockRule' => 'blocks', 'ForbiddenFilterRule' => 'filters', 'ForbiddenFunctionRule' => 'functions', 'EndBlockNameRule' => 'blocks'];

    public function __construct(private TwigCsFixerMapping $mapping = new TwigCsFixerMapping())
    {
    }

    /**
     * @param string      $source    what the configuration is called in the report
     * @param string      $workspace where Mago runs: the paths are written relative to it
     * @param string|null $directory where Twig-CS-Fixer runs, with the project's composer.json; null for the workspace
     */
    public function migrate(Config $config, string $source, string $workspace, ?string $directory = null): Migration
    {
        $workspace = realpath($workspace) ?: $workspace;
        $twigVersion = TwigVersion::lowest($directory ?? $workspace)
            ?? (null === $config->twigVersion ? null : TwigVersion::normalize($config->twigVersion))
            ?? '3.0';

        $unsupported = [];
        $silent = [];
        $translations = [];
        foreach ($this->merge($config->rules) as $rule) {
            if (!$rule->runs) {
                $silent[$rule->name()] = $rule->name();
            } elseif (!$rule->isBuiltIn()) {
                $unsupported[] = $rule->class;
            } elseif (!\in_array($translation = $this->mapping->translate($rule, $twigVersion), $translations, false)) {
                // The Symfony standard has three FileNameRule, one per directory.
                $translations[] = $translation;
            }
        }

        [$excludes, $single] = $this->excludes($config);
        $others = array_filter($config->files, static fn (string $file): bool => !str_ends_with($file, '.twig'));
        if ([] !== $others) {
            $unsupported[] = \sprintf('%d files without the `.twig` extension, such as `%s`: Mago only reads them when they are named on its command line.', \count($others), $this->relative($workspace, $others[array_key_first($others)]));
        }

        $paths = $config->directories;
        foreach ($config->files as $file) {
            // The finder may be given files one by one.
            if (str_ends_with($file, '.twig') && [] === array_filter($config->directories, static fn (string $path): bool => $file === $path || str_starts_with($file, $path.'/'))) {
                $paths[] = $file;
            }
        }
        $homonyms = array_map(static fn (Rule $rule): string => '`'.$rule->class.'`', $config->homonyms());

        $formats = [] !== array_filter($translations, static fn (Translation $translation): bool => Status::Missing !== $translation->status && [] === $translation->magoCodes());

        return new Migration(
            'Twig-CS-Fixer configuration '.$source,
            $translations,
            $unsupported,
            array_map(fn (string $path): string => $this->relative($workspace, $path), $excludes),
            array_map(fn (string $path): string => $this->relative($workspace, $path), $paths),
            formatterDefaults: $formats ? $this->formatterDefaults($config) : [],
            differences: [
                'Mago does not read `{# twig-cs-fixer-disable #}` comments. For a lint rule, write `{# @mago-expect lint:<rule> #}` above the line instead, or `{# @mago-ignore lint:<rule> #}`; for the formatter, `{# @mago-format-ignore-next #}`, or `{# @mago-format-ignore #}` for the whole file.',
                ...($formats ? ['`mago twig:fmt` puts a call or a condition written on several lines on one; hashes and arrays keep their lines.'] : []),
                'Mago has other Twig rules on by default, such as `no-dump` and `duplicate-key`. They stay on: set `enabled = false` for those you do not want.',
                ...([] === $silent ? [] : [\sprintf('The ruleset has %s, which Twig-CS-Fixer never runs: they fix nothing, and the configuration does not call `allowNonFixableRules()`. They are not migrated.', '`'.implode('`, `', $silent).'`')]),
                ...([] === $homonyms ? [] : [\sprintf('The parity run leaves %s out: Twig-CS-Fixer reports it under the name of one of its own rules.', implode(', ', $homonyms))]),
                ...(0 === $single ? [] : [\sprintf('The finder leaves out %d templates one by one: they are listed in `excludes` as they are today, a new one is not left out.', $single)]),
            ],
            twigVersion: $twigVersion,
        );
    }

    /**
     * @param list<Rule> $rules
     *
     * @return list<Rule>
     */
    private function merge(array $rules): array
    {
        $merged = [];
        foreach ($rules as $rule) {
            $option = $rule->isBuiltIn() ? self::LISTS[$rule->name()] ?? null : null;
            if (null === $option) {
                $merged[] = $rule;

                continue;
            }
            $previous = $merged[$rule->class] ?? null;
            $names = [...(array) ($previous->options[$option] ?? []), ...(array) ($rule->options[$option] ?? [])];
            $merged[$rule->class] = new Rule($rule->class, [$option => array_values(array_unique($names, \SORT_REGULAR))], $rule->runs);
        }

        return array_values($merged);
    }

    /**
     * What the finder leaves out of the directories it looks in: a finder filters with PHP code, so the
     * files it finds are compared to those there.
     *
     * @return array{list<string>, int} globs, and how many of them are for a single file
     */
    private function excludes(Config $config): array
    {
        $found = array_flip($config->files);
        $entered = array_flip($config->entered);
        $excludes = [];
        $single = 0;
        foreach ($config->directories as $directory) {
            if (is_dir($directory)) {
                $this->scan($directory, $found, [$directory => 0, ...$entered], $excludes, $single);
            }
        }

        return [array_values(array_unique($excludes)), $single];
    }

    /**
     * @param array<string, int> $found
     * @param array<string, int> $entered
     * @param list<string>       $excludes
     *
     * @return array{int, int} the templates in the directory the finder finds, and those it leaves out
     */
    private function scan(string $directory, array $found, array $entered, array &$excludes, int &$single): array
    {
        $kept = 0;
        $left = 0;
        $inner = [];
        $innerSingle = 0;
        foreach (scandir($directory) ?: [] as $name) {
            $path = $directory.'/'.$name;
            if ('.' === $name || '..' === $name) {
                continue;
            }
            if (is_link($path) && is_dir($path) && [] === array_filter(array_keys($found), static fn (string $file): bool => str_starts_with($file, $path.'/'))) {
                // Mago follows links, a finder only when it is told to.
                $inner[] = $path.'/**';

                continue;
            }
            if (is_dir($path)) {
                [$keptThere, $leftThere] = $this->scan($path, $found, $entered, $inner, $innerSingle);
                $kept += $keptThere;
                $left += $leftThere;
            } elseif (str_ends_with($name, '.twig') && is_file($path)) {
                if (isset($found[$path])) {
                    ++$kept;
                } else {
                    ++$left;
                    ++$innerSingle;
                    $inner[] = $path;
                }
            }
        }

        if (0 === $kept && 0 !== $left && !isset($entered[$directory])) {
            $excludes[] = $directory.'/**';
        } else {
            $excludes = [...$excludes, ...$inner];
            $single += $innerSingle;
        }

        return [$kept, $left];
    }

    private function relative(string $workspace, string $path): string
    {
        return match (true) {
            $path === $workspace => '.',
            str_starts_with($path, $workspace.'/') => substr($path, \strlen($workspace) + 1),
            default => $path,
        };
    }

    /**
     * @return array<string, bool|int|string>
     */
    private function formatterDefaults(Config $config): array
    {
        $settings = [
            // Twig-CS-Fixer breaks no line for its length, and wants a trailing comma where Mago would break one.
            'print-width' => CsFixerMigrator::UNLIMITED_WIDTH,
        ];
        foreach ($config->rules as $rule) {
            if ('IndentRule' === $rule->name()) {
                $width = $rule->options['spaceRatio'] ?? null;
                $settings['tab-width'] = \is_int($width) ? $width : 4;
                $settings['use-tabs'] = true === ($rule->options['useTab'] ?? false);
            }
        }

        return $settings;
    }
}
