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
     * @param array<string, array{command: list<string>, environment: array<string, string>, workingDirectory?: string}> $extensionHosts Mago extension workers to start, by name; without a working directory, Mago starts them in the configuration's
     * @param array<string, bool|int|string> $formatterDefaults [formatter] settings no translation asks for, chosen to leave the code as written
     * @param string|null $phpVersion the oldest PHP version the code runs on: Mago prints no syntax a newer one introduced
     * @param list<string>      $differences  what sets Mago apart from the source tool for every rule
     * @param string|null       $guardBaseline the `mago guard` baseline file, relative to the workspace
     * @param list<array{namespace: string, permit: list<string|array{path: string, kinds: list<string>}>, reason: string}> $perimeterDefaults `[[guard.perimeter.rules]]` no translation asks for: perimeter rules deny what they do not permit, so every other namespace is given one that permits all
     * @param list<string|array<string, string|list<string>>> $analyzerIgnore `[analyzer] ignore` entries: a code, or a code, a pattern and paths
     * @param string|null       $analyzerFailLevel `[analyzer] minimum-fail-level`: null for Mago's, which passes with warnings
     * @param array<string, array<string, bool|int|float|string|list<string>>> $lintDefaults `[linter.rules]` entries no translation asks for, such as an extension's own rules to turn off
     * @param string|null       $twigVersion  the oldest Twig version the templates run on, for a migration to `mago twig:lint` and `mago twig:fmt`: its lint rules, formatter settings and excludes are theirs. Null for the PHP tools
     */
    public function __construct(
        public string $source,
        public array $translations,
        public array $unsupported = [],
        public array $excludes = [],
        public array $paths = [],
        public array $includes = [],
        public array $extensionHosts = [],
        public array $formatterDefaults = [],
        public ?string $phpVersion = null,
        public array $differences = [],
        public ?string $guardBaseline = null,
        public array $perimeterDefaults = [],
        public array $analyzerIgnore = [],
        public ?string $analyzerFailLevel = null,
        public array $lintDefaults = [],
        public ?string $twigVersion = null,
    ) {
    }

    /**
     * @return array<string, array<string, bool|int|float|string|list<string>>> lint rule => options, in first-seen order
     */
    public function lintRules(): array
    {
        $rules = [];
        foreach ($this->translations as $translation) {
            foreach ($translation->lintRules as $rule => $options) {
                $functions = $rules[$rule]['functions'] ?? null;
                $rules[$rule] = [...$rules[$rule] ?? [], ...$options];
                // disallowed-functions: each source rule has functions of its own.
                if (\is_array($functions) && \is_array($options['functions'] ?? null)) {
                    $rules[$rule]['functions'] = array_values(array_unique([...$functions, ...$options['functions']]));
                }
            }
        }

        // cyclomatic-complexity checks methods and classes; PHPMD has a rule for each.
        if (isset($rules['cyclomatic-complexity'])) {
            $rules['cyclomatic-complexity'] += ['threshold' => self::NEVER, 'method-threshold' => self::NEVER];
        }

        return $rules;
    }

    /**
     * @return list<string> the codes of the extension rules the translations rely on
     */
    public function extensionCodes(): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (Translation $translation): array => $translation->extensionCodes, $this->translations))));
    }

    /**
     * @return list<array<string, string|list<string>>>
     */
    public function guardRestrictions(): array
    {
        return array_merge(...array_map(static fn (Translation $translation): array => $translation->guardRestrictions, $this->translations));
    }

    /**
     * @return list<array{namespace: string, permit: list<string|array{path: string, kinds: list<string>}>, reason: string}> the translations' perimeter rules, then the defaults
     */
    public function guardRules(): array
    {
        return [...array_merge(...array_map(static fn (Translation $translation): array => $translation->guardRules, $this->translations)), ...$this->perimeterDefaults];
    }

    /**
     * @param list<string> $paths
     */
    public function withPaths(array $paths): self
    {
        return new self($this->source, $this->translations, $this->unsupported, $this->excludes, $paths, $this->includes, $this->extensionHosts, $this->formatterDefaults, $this->phpVersion, $this->differences, $this->guardBaseline, $this->perimeterDefaults, $this->analyzerIgnore, $this->analyzerFailLevel, $this->lintDefaults, $this->twigVersion);
    }

    /**
     * @param string|null  $file        the guard baseline; null when the baseline holds no guard issue
     * @param list<string> $unsupported what is left unread once the baseline holds the rest
     * @param list<string> $differences what the baseline adds to the differences
     */
    public function withGuardBaseline(?string $file, array $unsupported, array $differences): self
    {
        return new self($this->source, $this->translations, $unsupported, $this->excludes, $this->paths, $this->includes, $this->extensionHosts, $this->formatterDefaults, $this->phpVersion, [...$this->differences, ...$differences], $file ?? $this->guardBaseline, $this->perimeterDefaults, $this->analyzerIgnore, $this->analyzerFailLevel, $this->lintDefaults, $this->twigVersion);
    }

    /**
     * @param array<string, array{command: list<string>, environment: array<string, string>, workingDirectory?: string}> $extensionHosts
     */
    public function withExtensionHosts(array $extensionHosts): self
    {
        return new self($this->source, $this->translations, $this->unsupported, $this->excludes, $this->paths, $this->includes, $extensionHosts, $this->formatterDefaults, $this->phpVersion, $this->differences, $this->guardBaseline, $this->perimeterDefaults, $this->analyzerIgnore, $this->analyzerFailLevel, $this->lintDefaults, $this->twigVersion);
    }

    /**
     * @return array<string, bool|list<string>> the [analyzer] settings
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
     * @return array<string, bool|int|string> the [formatter] settings
     */
    public function formatterSettings(): array
    {
        $settings = [];
        foreach ($this->translations as $translation) {
            $settings += $translation->formatterSettings;
        }

        return $settings + $this->formatterDefaults;
    }

    /**
     * @return list<Translation>
     */
    public function withStatus(Status $status): array
    {
        return array_values(array_filter($this->translations, static fn (Translation $translation): bool => $status === $translation->status));
    }
}
