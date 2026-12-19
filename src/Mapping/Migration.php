<?php

declare(strict_types=1);

namespace MagoMigrate\Mapping;

/**
 * Every translated rule of one source configuration, merged into the Mago settings they
 * need together.
 */
final readonly class Migration
{
    /** Disables one half of a Mago rule that checks two things when only the other half was asked for. */
    public const int NEVER = 1_000_000;

    /**
     * @param list<Translation> $translations
     * @param list<string>      $unsupported  source references the migration could not read
     * @param list<string>      $excludes     glob patterns of files to leave out
     * @param list<string>      $paths
     * @param list<string>      $includes     code Mago reads for its types without reporting on it, such as vendor
     */
    public function __construct(
        public string $source,
        public array $translations,
        public array $unsupported = [],
        public array $excludes = [],
        public array $paths = [],
        public array $includes = [],
    ) {
    }

    /**
     * @return array<string, array<string, bool|int|float|string|list<string>>> lint rule => options, in first-seen order
     */
    public function lintRules(): array
    {
        $rules = [];
        foreach ($this->translations as $translation) {
            if (null !== $translation->lintRule) {
                $rules[$translation->lintRule] = [...$rules[$translation->lintRule] ?? [], ...$translation->lintOptions];
            }
        }

        // cyclomatic-complexity checks methods and classes; PHPMD has a rule for each.
        if (isset($rules['cyclomatic-complexity'])) {
            $rules['cyclomatic-complexity'] += ['threshold' => self::NEVER, 'method-threshold' => self::NEVER];
        }

        return $rules;
    }

    /**
     * @return array<string, bool>
     */
    public function analyzerSettings(): array
    {
        $settings = [];
        foreach ($this->translations as $translation) {
            $settings = [...$settings, ...$translation->analyzerSettings];
        }

        return $settings;
    }

    /**
     * @return list<Translation>
     */
    public function withStatus(Status $status): array
    {
        return array_values(array_filter($this->translations, static fn (Translation $translation): bool => $status === $translation->status));
    }
}
