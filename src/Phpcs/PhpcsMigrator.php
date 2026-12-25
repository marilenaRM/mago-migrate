<?php

declare(strict_types=1);

namespace MagoMigrate\Phpcs;

use MagoMigrate\CsFixer\CsFixerMigrator;
use MagoMigrate\Mago\PhpVersion;
use MagoMigrate\Mapping\Combiner;
use MagoMigrate\Mapping\FileScope;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

final readonly class PhpcsMigrator
{
    public const string SUPPRESSIONS = 'Mago does not read `// phpcs:ignore`, `// phpcs:disable` and `// phpcs:ignoreFile`. For a lint rule, write `// @mago-expect lint:<rule>` above the line instead, or `// @mago-ignore lint:<rule>`; for the formatter, `// @mago-format-ignore-next` or `// @mago-format-ignore-start` and `-end`.';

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
            if (null !== $reason = self::unsupported($sniff)) {
                $unsupported[$reason] = $reason;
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
            Combiner::combine($translated, array_map(static fn (Sniff $sniff): FileScope => new FileScope($sniff->excludePatterns, array_map(Pattern::toGlob(...), $sniff->excludePatterns), $sniff->includePatterns), $sniffs)),
            array_values($unsupported),
            $excludes,
            $paths,
            $includes,
            formatterDefaults: $formats ? self::formatterDefaults() : [],
            phpVersion: $phpVersion,
            differences: [
                self::SUPPRESSIONS,
                ...($ruleset->warnings ? [] : ['The ruleset hides warnings: a sniff that only warns reports nothing with it, and the Mago rule taking it over still reports.']),
            ],
        );
    }

    /**
     * @return string|null why a sniff is not migrated, or its code; null when it is
     */
    public static function unsupported(Sniff $sniff): ?string
    {
        $standard = $sniff->standard();

        return match (true) {
            isset(self::PACKAGES[$standard]) => \sprintf('The %s standard: %s sets Mago up for it, install that instead of a translation.', $standard, '`'.self::PACKAGES[$standard].'`'),
            !\in_array($standard, PhpcsMapping::STANDARDS, true) => $sniff->code,
            default => null,
        };
    }

    /**
     * Mago's PSR-12 preset, then what leaves the code as written where PHP_CodeSniffer accepts it.
     *
     * @return array<string, bool|int|string>
     */
    public static function formatterDefaults(): array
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
