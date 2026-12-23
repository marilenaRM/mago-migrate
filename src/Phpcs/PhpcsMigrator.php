<?php

declare(strict_types=1);

namespace MagoMigrate\Phpcs;

use MagoMigrate\CsFixer\CsFixerMigrator;
use MagoMigrate\Mago\PhpVersion;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

final readonly class PhpcsMigrator
{
    /** Standards that have a Mago package of their own. */
    private const array PACKAGES = [
        'Drupal' => 'drupal/mago',
        'DrupalPractice' => 'drupal/mago',
        'CakePHP' => 'cakephp/mago-rules',
    ];

    public function __construct(
        private RulesetReader $reader,
        private PhpcsMapping $mapping = new PhpcsMapping(),
    ) {
    }

    /**
     * @param string       $source       a ruleset file, or standard names such as `PSR12`
     * @param list<string> $paths        the ruleset's own `<file>` elements when empty
     * @param list<string> $includes
     * @param string|null  $composerJson the project's composer.json, for the oldest PHP version it supports
     * @param string|null  $workspace    where Mago runs: the `<file>` elements are written relative to it
     */
    public function migrate(string $source, array $paths = [], array $includes = [], ?string $composerJson = null, ?string $workspace = null): Migration
    {
        $ruleset = $this->reader->read($source);
        if ([] === $paths) {
            $root = (realpath($workspace ?? '.') ?: '.').'/';
            foreach ($ruleset->paths as $path) {
                $paths[] = $path.'/' === $root ? '.' : (str_starts_with($path, $root) ? substr($path, \strlen($root)) : $path);
            }
        }

        return $this->fromRuleset($ruleset, $paths, $includes, null === $composerJson ? null : PhpVersion::lowest($composerJson));
    }

    /**
     * @param list<string> $paths
     * @param list<string> $includes
     */
    public function fromRuleset(Ruleset $ruleset, array $paths = [], array $includes = [], ?string $phpVersion = null): Migration
    {
        $unsupported = [];
        $translated = [];
        $sniffs = [];
        foreach ($ruleset->sniffs as $sniff) {
            $standard = $sniff->standard();
            if (isset(self::PACKAGES[$standard])) {
                $unsupported[$standard] = \sprintf('The %s standard: %s sets Mago up for it, install that instead of a translation.', $standard, '`'.self::PACKAGES[$standard].'`');
            } elseif (!\in_array($standard, PhpcsMapping::STANDARDS, true)) {
                $unsupported[] = $sniff->code;
            } else {
                $sniffs[] = $sniff;
                $translated[] = $this->mapping->translate($sniff, $ruleset);
            }
        }

        $excludes = [];
        foreach ($ruleset->excludePatterns as $pattern) {
            $glob = Pattern::toGlob($pattern);
            null === $glob ? $unsupported[] = \sprintf('The exclude-pattern `%s`: a regular expression Mago\'s globs cannot say.', $pattern) : $excludes[] = $glob;
        }

        $formats = [] !== array_filter($translated, static fn (Translation $translation): bool => Status::Missing !== $translation->status && [] === $translation->magoCodes());

        return new Migration(
            'PHP_CodeSniffer ruleset '.$ruleset->source,
            $this->settleConflicts($this->scope($translated, $sniffs)),
            array_values($unsupported),
            $excludes,
            $paths,
            $includes,
            formatterDefaults: $formats ? $this->defaults($ruleset) : [],
            phpVersion: $phpVersion,
            differences: [
                'Mago does not read `// phpcs:ignore`, `// phpcs:disable` and `// phpcs:ignoreFile`. For a lint rule, write `// @mago-expect lint:<rule>` above the line instead, or `// @mago-ignore lint:<rule>`; for the formatter, `// @mago-format-ignore-next` or `// @mago-format-ignore-start` and `-end`.',
                ...($ruleset->warnings ? [] : ['The ruleset hides warnings: a sniff that only warns reports nothing with it, and the Mago rule taking it over still reports.']),
            ],
        );
    }

    /**
     * A sniff the ruleset keeps from some files: a lint rule can leave them out too, unless another
     * sniff needs the same rule there. The formatter has one setting for every file.
     *
     * @param list<Translation> $translations
     * @param list<Sniff>       $sniffs       one per translation
     *
     * @return list<Translation>
     */
    private function scope(array $translations, array $sniffs): array
    {
        $scopes = [];
        foreach ($translations as $index => $translation) {
            foreach (array_keys($translation->lintRules) as $rule) {
                $scopes[$rule][] = $sniffs[$index]->excludePatterns;
            }
        }

        $scoped = [];
        foreach ($translations as $index => $translation) {
            $patterns = $sniffs[$index]->excludePatterns;
            if (Status::Missing === $translation->status || ([] === $patterns && [] === $sniffs[$index]->includePatterns)) {
                $scoped[] = $translation;

                continue;
            }

            $globs = array_map(Pattern::toGlob(...), $patterns);
            $lintRules = $translation->lintRules;
            $exact = [] !== $lintRules && [] === $sniffs[$index]->includePatterns && !\in_array(null, $globs, true);
            foreach (array_keys($lintRules) as $rule) {
                $exact = $exact && 1 === \count(array_unique($scopes[$rule], \SORT_REGULAR));
            }
            if ($exact) {
                foreach (array_keys($lintRules) as $rule) {
                    $lintRules[$rule]['exclude'] = array_values(array_filter($globs, \is_string(...)));
                }
                $scoped[] = $this->copy($translation, $translation->status, $lintRules, $translation->notes);

                continue;
            }

            $scoped[] = $this->copy($translation, Status::Approximate, $lintRules, [
                ...$translation->notes,
                [] === $patterns
                    ? \sprintf('The ruleset runs it on %s only; Mago on every file.', $this->code($sniffs[$index]->includePatterns))
                    : \sprintf('The ruleset keeps it from %s; Mago checks these files too.', $this->code($patterns)),
            ]);
        }

        return $scoped;
    }

    /**
     * Two sniffs may want the same formatter setting or lint option set two ways: the first one has it.
     *
     * @param list<Translation> $translations
     *
     * @return list<Translation>
     */
    private function settleConflicts(array $translations): array
    {
        $settings = [];
        $settled = [];
        foreach ($translations as $translation) {
            $notes = [];
            foreach ($translation->formatterSettings as $setting => $value) {
                $settings[$setting] ??= [$value, $translation->sourceRule];
                if ($value !== $settings[$setting][0]) {
                    $notes[] = \sprintf('%s sets `%s` the other way.', $settings[$setting][1], $setting);
                }
            }
            $settled[] = [] === $notes ? $translation : $this->copy($translation, Status::Approximate, $translation->lintRules, [...$translation->notes, ...$notes]);
        }

        return $settled;
    }

    /**
     * @param array<string, array<string, bool|int|float|string|list<string>>> $lintRules
     * @param list<string>                                                     $notes
     */
    private function copy(Translation $translation, Status $status, array $lintRules, array $notes): Translation
    {
        return new Translation($translation->sourceRule, $status, $lintRules, $translation->analyzerCodes, $translation->analyzerSettings, $notes, formatterSettings: $translation->formatterSettings);
    }

    /**
     * @param list<string> $patterns
     */
    private function code(array $patterns): string
    {
        return '`'.implode('`, `', $patterns).'`';
    }

    /**
     * Mago's PSR-12 preset, then what leaves the code as written where PHP_CodeSniffer accepts it.
     *
     * @return array<string, bool|int|string>
     */
    private function defaults(Ruleset $ruleset): array
    {
        return [
            'preset' => 'psr-12',
            // The preset prints `( $a + $b )`, which PSR-12's sniffs refuse in a condition or a call.
            'space-within-grouping-parenthesis' => false,
            // The preset removes trailing commas; PSR-12 has no rule on them, and most code written since PHP 7.3 has them.
            'trailing-comma' => true,
            'print-width' => CsFixerMigrator::UNLIMITED_WIDTH,
            ...array_fill_keys(array_keys(CsFixerMigrator::PRESERVED_BREAKS), true),
            'break-promoted-properties-list' => false,
            'array-table-style-alignment' => false,
        ];
    }
}
