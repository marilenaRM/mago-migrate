<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Parity\ProcessRunner;

/**
 * The parameters of a PHPStan configuration that its own rules depend on, its includes merged,
 * as `phpstan dump-parameters` prints them.
 */
final readonly class Parameters
{
    /** The boolean parameters the level mapping reads. */
    public const array FLAGS = ['checkUninitializedProperties', 'checkMissingOverrideMethodAttribute', 'missingCheckedExceptionInThrows'];

    /**
     * @param list<string>                                                                                                           $paths        absolute
     * @param list<string>                                                                                                           $excludePaths absolute, or patterns
     * @param list<string|array{message?: string, messages?: list<string>, identifier?: string, identifiers?: list<string>, path?: string, paths?: list<string>, count?: int}> $ignoreErrors
     * @param array<string, bool>                                                                                                    $flags        of FLAGS
     */
    public function __construct(
        public ?int $level,
        public array $paths = [],
        public array $excludePaths = [],
        public array $ignoreErrors = [],
        public bool $treatPhpDocTypesAsCertain = true,
        public bool $reportUnmatchedIgnoredErrors = true,
        public array $flags = [],
    ) {
    }

    /**
     * @param string $phpstan   PHPStan's binary
     * @param string $config    the PHPStan configuration
     * @param string $workspace where PHPStan's CLI runs
     */
    public static function read(string $phpstan, string $config, string $workspace, ProcessRunner $process = new ProcessRunner()): self
    {
        $output = $process->run([\PHP_BINARY, $phpstan, 'dump-parameters', '-c', $config, '--json'], $workspace);

        /** @var array<string, mixed> $parameters */
        $parameters = json_decode($output, true, flags: \JSON_THROW_ON_ERROR);

        return self::fromArray($parameters);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public static function fromArray(array $parameters): self
    {
        /** @var array{analyse?: list<string>, analyseAndScan?: list<string>} $excludes */
        $excludes = $parameters['excludePaths'] ?? [];
        /** @var array{check?: array{missingCheckedExceptionInThrows?: bool}} $exceptions */
        $exceptions = $parameters['exceptions'] ?? [];

        $flags = [];
        foreach (self::FLAGS as $flag) {
            $flags[$flag] = true === ($parameters[$flag] ?? false);
        }
        $flags['missingCheckedExceptionInThrows'] = true === ($exceptions['check']['missingCheckedExceptionInThrows'] ?? false);

        /** @var list<string> $paths */
        $paths = $parameters['paths'] ?? [];
        /** @var list<string|array{message?: string, messages?: list<string>, identifier?: string, identifiers?: list<string>, path?: string, paths?: list<string>, count?: int}> $ignoreErrors */
        $ignoreErrors = $parameters['ignoreErrors'] ?? [];

        return new self(
            self::level($parameters['level'] ?? null),
            $paths,
            // PHPStan's container always normalises excludePaths to its two lists.
            [...$excludes['analyse'] ?? [], ...$excludes['analyseAndScan'] ?? []],
            $ignoreErrors,
            false !== ($parameters['treatPhpDocTypesAsCertain'] ?? true),
            false !== ($parameters['reportUnmatchedIgnoredErrors'] ?? true),
            $flags,
        );
    }

    /**
     * @return int|null null when the configuration sets no level: PHPStan then runs only the rules it lists
     */
    private static function level(mixed $level): ?int
    {
        return match (true) {
            'max' === $level => LevelMapping::MAX,
            \is_int($level) => min($level, LevelMapping::MAX),
            \is_string($level) && ctype_digit($level) => min((int) $level, LevelMapping::MAX),
            default => null,
        };
    }
}
