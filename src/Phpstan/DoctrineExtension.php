<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Extension\Doctrine\DqlCalls;
use MagoMigrate\Extension\Doctrine\EntityClasses;
use MagoMigrate\Extension\Doctrine\RepositoryCalls;
use MagoMigrate\Extension\Doctrine\Settings;
use MagoMigrate\Extension\Doctrine\UndefinedMethods;
use MagoMigrate\Extension\DoctrineExtension as Plugin;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Finding;

/**
 * phpstan/phpstan-doctrine in Mago: no Mago extension existed for Doctrine, so mago-migrate ships
 * one, `bin/doctrine-extension`, which reads the mapping with the project's own Doctrine.
 */
final readonly class DoctrineExtension implements MagoCounterpart
{
    public const string EXTENSION_HOST = 'doctrine';

    private const string RULES_NAMESPACE = 'PHPStan\Rules\Doctrine\ORM\\';

    private const string TYPES_NOTE = 'A type that is not Doctrine\'s own nor one phpstan-doctrine describes is not checked: descriptors registered in the PHPStan configuration are not read. Mago takes an integer for a float.';
    private const string RELATIONS_NOTE = 'Mago also reports a property that expects an `ArrayCollection`: Doctrine sets its own `Collection`. On a nullable collection PHPStan also claims that the property does not expect what the database contains; Mago does not.';
    private const string DQL_NOTE = 'Checks the literal DQL given to `createQuery()`, as PHPStan does.';
    private const string QUERY_BUILDER_NOTE = 'Mago does not follow the calls on a query builder: the DQL it builds is not checked.';

    /** Rule => the PHPStan identifiers it reports, the plugin's codes, whether they are equivalent, and what sets them apart, as tests/Fixtures/phpstan-doctrine shows. */
    private const array RULES = [
        'EntityNotFinalRule' => [['doctrine.finalEntity'], [EntityClasses::FINAL_ENTITY], true, null],
        'EntityConstructorNotFinalRule' => [['doctrine.finalConstructor'], [EntityClasses::FINAL_CONSTRUCTOR], true, null],
        'EntityMappingExceptionRule' => [['doctrine.mapping'], [EntityClasses::MAPPING], true, null],
        'RepositoryMethodCallRule' => [['doctrine.findByArgument', 'doctrine.findOneByArgument', 'doctrine.countArgument'], [RepositoryCalls::CODE], true, null],
        'EntityColumnRule' => [['doctrine.columnType', 'doctrine.enumType', 'doctrine.descriptorNotFound'], [EntityClasses::COLUMN, EntityClasses::ENUM, EntityClasses::UNKNOWN_TYPE], false, self::TYPES_NOTE],
        'EntityRelationRule' => [['doctrine.associationType'], [EntityClasses::ASSOCIATION], false, self::RELATIONS_NOTE],
        'DqlRule' => [['doctrine.dql'], [DqlCalls::CODE], true, self::DQL_NOTE],
        'QueryBuilderDqlRule' => [['doctrine.dql', 'doctrine.queryBuilderDynamic', 'doctrine.queryBuilderDynamicArgument', 'doctrine.internalError'], [], false, self::QUERY_BUILDER_NOTE],
    ];

    /** What Doctrine cannot tell without the object manager of the project. */
    private const array NEEDS_LOADER = ['EntityMappingExceptionRule', 'DqlRule'];

    /**
     * @param list<string> $rules the phpstan-doctrine rules the configuration runs, without their namespace
     */
    private function __construct(
        private array $rules,
        private Settings $settings,
        private ?int $level,
        private ?string $worker,
    ) {
    }

    public static function of(Parameters $parameters, ?BridgeListing $listing, ?string $worker): ?self
    {
        if (null === $parameters->doctrine) {
            return null;
        }

        $rules = array_keys(self::RULES);
        if (null !== $listing) {
            $rules = array_values(array_filter($rules, static fn (string $rule): bool => isset($listing->skipped[self::RULES_NAMESPACE.$rule])));
        }

        return new self($rules, $parameters->doctrine, $parameters->level, $worker);
    }

    public static function workerFile(): string
    {
        return 'marilena/mago-migrate/bin/doctrine-extension';
    }

    public static function codesFor(string $identifier): array
    {
        if ('method.notFound' === $identifier) {
            return [Plugin::issueCode(UndefinedMethods::CODE)];
        }

        $codes = [];
        foreach (self::RULES as [$identifiers, $ruleCodes]) {
            if (\in_array($identifier, $identifiers, true)) {
                $codes = [...$codes, ...$ruleCodes];
            }
        }

        return array_values(array_unique(array_map(Plugin::issueCode(...), $codes)));
    }

    public static function lintRulesFor(string $identifier): array
    {
        return [];
    }

    public static function subject(Finding $finding): ?string
    {
        return null;
    }

    public static function recommendation(): string
    {
        return '`phpstan/phpstan-doctrine`: without mago-migrate\'s doctrine-extension, Mago has neither its rules nor the types it gives repositories.';
    }

    public function translations(): array
    {
        $translations = [];
        foreach ($this->rules as $rule) {
            [, $codes, $equivalent, $note] = self::RULES[$rule];
            $translations[] = match (true) {
                [] === $codes => Translation::missing(self::RULES_NAMESPACE.$rule, (string) $note),
                null === $this->worker => Translation::missing(self::RULES_NAMESPACE.$rule, 'mago-migrate\'s doctrine-extension checks it.'),
                null === $this->settings->objectManagerLoader && \in_array($rule, self::NEEDS_LOADER, true) => new Translation(
                    self::RULES_NAMESPACE.$rule,
                    Status::Equivalent,
                    analyzerCodes: array_map(Plugin::issueCode(...), $codes),
                    notes: ['Checks nothing without `doctrine.objectManagerLoader`, in PHPStan as in Mago.'],
                ),
                default => new Translation(
                    self::RULES_NAMESPACE.$rule,
                    $equivalent ? Status::Equivalent : Status::Approximate,
                    analyzerCodes: array_map(Plugin::issueCode(...), $codes),
                    notes: null === $note ? [] : [$note],
                ),
            };
        }

        return $translations;
    }

    public function ignoredCodes(): array
    {
        if (null === $this->worker) {
            return [];
        }

        $used = array_merge(...array_map(static fn (string $rule): array => self::RULES[$rule][1], $this->rules));
        $ignored = array_values(array_diff(array_merge(...array_column(self::RULES, 1)), $used));
        // PHPStan's own `method.notFound`: from level 2 on anything but `$this`.
        if (null === $this->level || $this->level < 2) {
            $ignored[] = UndefinedMethods::CODE;
        }

        return array_map(Plugin::issueCode(...), $ignored);
    }

    public function lintDefaults(): array
    {
        return [];
    }

    public function differences(): array
    {
        return null === $this->worker ? [] : ['The types phpstan-doctrine infers for the results of a query, from its DQL, have no counterpart: Mago sees `mixed` there.'];
    }

    public function host(callable $path, ?string $workingDirectory): ?array
    {
        if (null === $this->worker) {
            return null;
        }

        $loader = $this->settings->objectManagerLoader;
        $settings = new Settings(
            null === $loader ? null : $path($loader),
            $this->settings->reportUnknownTypes,
            $this->settings->allowNullablePropertyForRequiredField,
            $this->settings->repositoryClass,
            $this->settings->checkOrderByFields,
        );
        $host = [
            'command' => ['php', $this->worker],
            'environment' => [Plugin::VARIABLE => $settings->encode()],
        ];
        if (null !== $workingDirectory) {
            $host['workingDirectory'] = $workingDirectory;
        }

        return $host;
    }
}
