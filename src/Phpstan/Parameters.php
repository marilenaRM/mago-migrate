<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Extension\DeadCode\MemberKind;
use MagoMigrate\Extension\DeadCode\Settings as DeadCodeSettings;
use MagoMigrate\Extension\Doctrine\Settings;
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
     * @param bool                                                                                                                   $symfony      whether phpstan/phpstan-symfony is included
     * @param string|null                                                                                                            $symfonyContainerXmlPath the compiled container phpstan-symfony reads, absolute
     * @param list<string>                                                                                                           $otherExtensions the other phpstan/* extensions included, by package name
     * @param array<string, bool>|null                                                                                               $phpunit      phpstan-phpunit's parameters, one per rule; null when it is not included
     * @param Settings|null                                                                                                          $doctrine     phpstan-doctrine's parameters; null when it is not included
     * @param DeadCodeSettings|null                                                                                                  $deadCode     dead-code-detector's parameters; null when it is not included
     */
    public function __construct(
        public ?int $level,
        public array $paths = [],
        public array $excludePaths = [],
        public array $ignoreErrors = [],
        public bool $treatPhpDocTypesAsCertain = true,
        public bool $reportUnmatchedIgnoredErrors = true,
        public array $flags = [],
        public bool $symfony = false,
        public ?string $symfonyContainerXmlPath = null,
        public array $otherExtensions = [],
        public ?array $phpunit = null,
        public bool $checkFunctionNameCase = false,
        public ?Settings $doctrine = null,
        public ?DeadCodeSettings $deadCode = null,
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
        $parameters = json_decode(self::repair($output), true, flags: \JSON_THROW_ON_ERROR);

        return self::fromArray($parameters);
    }

    /**
     * PHPStan prints its JSON through Symfony's console formatter, which takes the backslash before a `<`
     * or a `>` for its own escape and drops it: `array\\<string` in a message comes out as `array\<string`,
     * no longer JSON. JSON never has an odd number of backslashes there, so the one missing is known.
     */
    private static function repair(string $json): string
    {
        return (string) preg_replace('/(?<!\\\\)(?:\\\\{2})*\\\\(?=[<>])/', '$0\\\\', $json);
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

        // An extension declares its own parameters: that is how PHPStan's dump tells it is included.
        /** @var array{containerXmlPath?: string|null} $symfony */
        $symfony = $parameters['symfony'] ?? [];

        return new self(
            self::level($parameters['level'] ?? null),
            $paths,
            // PHPStan's container always normalises excludePaths to its two lists.
            [...$excludes['analyse'] ?? [], ...$excludes['analyseAndScan'] ?? []],
            $ignoreErrors,
            false !== ($parameters['treatPhpDocTypesAsCertain'] ?? true),
            false !== ($parameters['reportUnmatchedIgnoredErrors'] ?? true),
            $flags,
            isset($parameters['symfony']),
            $symfony['containerXmlPath'] ?? null,
            array_keys(array_filter([
                'phpstan/phpstan-strict-rules' => true === ($parameters['strictRulesInstalled'] ?? false),
                'phpstan/phpstan-deprecation-rules' => true === ($parameters['deprecationRulesInstalled'] ?? false),
            ])),
            self::phpunit($parameters['phpunit'] ?? null),
            true === ($parameters['checkFunctionNameCase'] ?? false),
            self::doctrine($parameters),
            self::deadCode($parameters),
        );
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private static function doctrine(array $parameters): ?Settings
    {
        if (!isset($parameters['doctrine'])) {
            return null;
        }
        /** @var array{objectManagerLoader?: string|null, reportUnknownTypes?: bool, allowNullablePropertyForRequiredField?: bool, ormRepositoryClass?: string|null, repositoryClass?: string|null} $doctrine */
        $doctrine = $parameters['doctrine'];
        /** @var array{bleedingEdge?: bool} $toggles */
        $toggles = $parameters['featureToggles'] ?? [];

        return new Settings(
            $doctrine['objectManagerLoader'] ?? null,
            $doctrine['reportUnknownTypes'] ?? false,
            $doctrine['allowNullablePropertyForRequiredField'] ?? false,
            $doctrine['ormRepositoryClass'] ?? $doctrine['repositoryClass'] ?? null,
            $toggles['bleedingEdge'] ?? false,
        );
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private static function deadCode(array $parameters): ?DeadCodeSettings
    {
        if (!isset($parameters['shipmonkDeadCode'])) {
            return null;
        }
        /** @var array{
         *     trackMixedAccess?: bool|null,
         *     reportTransitivelyDeadMethodAsSeparateError?: bool,
         *     detect?: array{deadMethods?: bool, deadConstants?: bool, deadEnumCases?: bool, deadProperties?: array{neverRead?: bool, neverWritten?: bool}},
         *     usageProviders?: array<string, array{enabled?: bool|null, containerXmlPaths?: list<string>, configDir?: string|null, composerJsonPath?: string|null}>,
         *     usageExcluders?: array{tests?: array{enabled?: bool, devPaths?: list<string>|null}, usageOverMixed?: array{enabled?: bool}},
         * } $deadCode
         */
        $deadCode = $parameters['shipmonkDeadCode'];
        /** @var array{containerXmlPath?: string|null} $symfony */
        $symfony = $parameters['symfony'] ?? [];

        $detect = $deadCode['detect'] ?? [];
        $ignored = array_keys(array_filter([
            MemberKind::Method->code() => false === ($detect['deadMethods'] ?? true),
            MemberKind::Constant->code() => false === ($detect['deadConstants'] ?? true),
            MemberKind::EnumCase->code() => false === ($detect['deadEnumCases'] ?? true),
            MemberKind::Read->code() => false === ($detect['deadProperties']['neverRead'] ?? true),
            MemberKind::Write->code() => false === ($detect['deadProperties']['neverWritten'] ?? true),
        ]));
        $providers = $deadCode['usageProviders'] ?? [];
        $containers = $providers['symfony']['containerXmlPaths'] ?? [];
        $tests = $deadCode['usageExcluders']['tests'] ?? [];

        return new DeadCodeSettings(
            $ignored,
            $deadCode['reportTransitivelyDeadMethodAsSeparateError'] ?? false,
            true === ($deadCode['usageExcluders']['usageOverMixed']['enabled'] ?? false) || false === ($deadCode['trackMixedAccess'] ?? null),
            $tests['enabled'] ?? false,
            $tests['devPaths'] ?? null,
            // Null leaves it to what the project has installed.
            array_filter(array_map(static fn (array $provider): ?bool => $provider['enabled'] ?? null, $providers), static fn (?bool $enabled): bool => null !== $enabled),
            [] === $containers && isset($symfony['containerXmlPath']) ? [$symfony['containerXmlPath']] : $containers,
            $providers['symfony']['configDir'] ?? null,
            $providers['composer']['composerJsonPath'] ?? null,
        );
    }

    /**
     * A parameter is a boolean, or a list of them that must all be true.
     *
     * @return array<string, bool>|null
     */
    private static function phpunit(mixed $parameters): ?array
    {
        if (!\is_array($parameters)) {
            return null;
        }

        $flags = [];
        foreach ($parameters as $name => $value) {
            $flags[(string) $name] = \is_array($value) ? !\in_array(false, $value, true) : true === $value;
        }

        return $flags;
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
