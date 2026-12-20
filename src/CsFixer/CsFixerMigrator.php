<?php

declare(strict_types=1);

namespace MagoMigrate\CsFixer;

use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Translation;

final readonly class CsFixerMigrator
{
    public const int UNLIMITED_WIDTH = 1000;

    /**
     * Mago settings that keep the line breaks the code has, where it would fit on one line, and the
     * fixers that decide those line breaks themselves.
     */
    private const array PRESERVED_BREAKS = [
        'preserve-breaking-member-access-chain' => [],
        'preserve-breaking-argument-list' => ['method_argument_space'],
        'preserve-breaking-parameter-list' => ['method_argument_space'],
        'preserve-breaking-attribute-list' => ['method_argument_space', 'attribute_block_no_spaces'],
        'preserve-breaking-conditional-expression' => ['operator_linebreak'],
        'preserve-breaking-condition-expression' => ['operator_linebreak'],
        'preserve-breaking-binary-expression' => ['operator_linebreak'],
        'preserve-breaking-array-like' => [],
    ];

    public function __construct(
        private RulesReader $reader = new RulesReader(),
        private CsFixerMapping $mapping = new CsFixerMapping(),
    ) {
    }

    /**
     * @param string       $source a configuration file, or a rule list such as `@Symfony,-yoda_style`
     * @param list<string> $paths
     * @param list<string> $includes
     * @param string|null  $composerJson the project's composer.json, for the oldest PHP version it supports
     */
    public function migrate(string $source, array $paths = [], array $includes = [], ?string $composerJson = null): Migration
    {
        return $this->fromRules($this->reader->read($source), $paths, $includes, null === $composerJson ? null : $this->phpVersion($composerJson));
    }

    /**
     * @param list<string> $paths
     * @param list<string> $includes
     */
    public function fromRules(Rules $rules, array $paths = [], array $includes = [], ?string $phpVersion = null): Migration
    {
        $translations = array_map(fn (string $fixer): Translation => $this->mapping->translate($fixer, $rules), array_keys($rules->fixers));

        return new Migration(
            'PHP-CS-Fixer configuration '.$rules->source,
            $translations,
            $rules->unsupported,
            paths: $paths,
            includes: $includes,
            formatterDefaults: $this->defaults($rules),
            phpVersion: $phpVersion,
        );
    }

    private static function breaksLines(Rules $rules, string $fixer): bool
    {
        $options = $rules->fixers[$fixer] ?? null;

        return match ($fixer) {
            // Only these join a list broken over lines; ensure_fully_multiline keeps it broken.
            'method_argument_space' => \is_string($options['on_multiline'] ?? null) && str_starts_with($options['on_multiline'], 'ensure_single_line'),
            default => null !== $options,
        };
    }

    /**
     * The lowest version `require.php` allows, as PHP-CS-Fixer reads it: Mago's formatter would
     * otherwise print syntax of the latest PHP, such as `new Foo()->bar()` (8.4).
     */
    private function phpVersion(string $composerJson): ?string
    {
        if (!is_file($composerJson)) {
            return null;
        }

        $composer = json_decode((string) file_get_contents($composerJson), true);
        $constraint = \is_array($composer) && \is_array($composer['require'] ?? null) ? ($composer['require']['php'] ?? null) : null;

        if (!\is_string($constraint) || 0 === preg_match_all('/\d+\.\d+/', $constraint, $matches)) {
            return null;
        }
        $versions = $matches[0];
        usort($versions, static fn (string $a, string $b): int => version_compare($a, $b));

        return $versions[0];
    }

    /**
     * Mago formats what the configuration leaves free too. Where it can leave the code as
     * written, it does: PHP-CS-Fixer never joins lines nor sorts imports unless asked.
     *
     * @return array<string, bool|int|string>
     */
    private function defaults(Rules $rules): array
    {
        // PHP-CS-Fixer never breaks a line for its length: Mago would, at 120 columns.
        $defaults = ['print-width' => self::UNLIMITED_WIDTH];
        foreach (self::PRESERVED_BREAKS as $setting => $fixers) {
            if ([] === array_filter($fixers, static fn (string $fixer): bool => self::breaksLines($rules, $fixer))) {
                $defaults[$setting] = true;
            }
        }
        if (!$rules->has('ordered_imports')) {
            $defaults['sort-uses'] = 'preserve';
        }
        if (!$rules->has('single_line_empty_body')) {
            // PHP-CS-Fixer's brace fixers put an empty body's closing brace on its own line.
            $defaults += [
                'inline-empty-classlike-braces' => false,
                'inline-empty-function-braces' => false,
                'inline-empty-method-braces' => false,
                'inline-empty-constructor-braces' => false,
                'inline-empty-closure-braces' => false,
                'inline-empty-anonymous-class-braces' => false,
            ];
        }
        if (!$rules->has('multiline_promoted_properties')) {
            $defaults['break-promoted-properties-list'] = false;
        }
        if ('    ' !== $rules->indent) {
            $defaults += str_contains($rules->indent, "\t") ? ['use-tabs' => true] : ['tab-width' => \strlen($rules->indent)];
        }

        return $defaults;
    }
}
