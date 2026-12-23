<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Finding;

/**
 * A phpstan/* extension and the Mago extension that takes it over: what the generated mago.toml
 * needs, once the project has the Mago extension.
 */
interface MagoCounterpart
{
    /**
     * @param BridgeListing|null $listing knows which rules run; without it, the parameters alone tell
     * @param string|null        $worker  the Mago extension's worker, as Mago starts it; null when the project does not have it
     *
     * @return self|null null when the configuration does not include the phpstan/* extension
     */
    public static function of(Parameters $parameters, ?BridgeListing $listing, ?string $worker): ?self;

    /** The Mago extension's worker, in the vendor directory. */
    public static function workerFile(): string;

    /**
     * @return list<string> the `mago analyze` codes for a PHPStan identifier
     */
    public static function codesFor(string $identifier): array;

    /**
     * @return list<string> the `mago lint` rules for a PHPStan identifier
     */
    public static function lintRulesFor(string $identifier): array;

    /**
     * What a finding is about, for the two tools to agree when their lines differ; null when only the line tells.
     */
    public static function subject(Finding $finding): ?string;

    /**
     * What is lost without the Mago extension.
     */
    public static function recommendation(): string;

    /**
     * @return list<Translation> one per rule the configuration runs
     */
    public function translations(): array;

    /**
     * @return list<string> the `mago analyze` codes to ignore: PHPStan reports nothing like them with this configuration
     */
    public function ignoredCodes(): array;

    /**
     * @return array<string, array<string, bool|string>> the options of the `mago lint` rules no translation asks for: those to turn off for the same reason, and those a parameter turns on
     */
    public function lintDefaults(): array;

    /**
     * @return list<string> what to know to read Mago's output, for the report
     */
    public function differences(): array;

    /**
     * @param callable(string): string $path a path as the mago.toml writes it
     *
     * @return array{command: list<string>, environment: array<string, string>, workingDirectory?: string}|null
     */
    public function host(callable $path, ?string $workingDirectory): ?array;
}
