<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Finding;

/**
 * phpstan/phpstan-phpunit in Mago: friendsofmago/mago-phpunit gives Mago the types of mocks and
 * assertions, and checks what phpstan-phpunit's rules check, in `mago analyze` or in `mago lint`.
 */
final readonly class PhpunitExtension implements MagoCounterpart
{
    public const string EXTENSION_HOST = 'phpunit';

    private const string RULES_NAMESPACE = 'PHPStan\Rules\PHPUnit\\';

    private const array ENABLED = ['enabled' => true, 'level' => 'Error'];

    private const string SPECIFIC_NOTE = 'A `mago lint` rule: it checks test methods only, and one rule covers `null`, `true` and `false`, in `assertEquals()` too.';
    private const string COVERS_NOTE = 'Mago reports the tag, PHPStan the class or method under it. Mago checks attributes too, and annotations on PHPUnit 10 and 11 only, as PHPUnit 12 ignores them.';
    private const string ANNOTATION_NOTE = 'Mago reports the annotation, PHPStan the class or method under it; and on PHPUnit 10 and 11 only, as PHPUnit 12 ignores annotations.';
    private const string VERSION_NOTE = 'Mago does not report a version the project never runs on, and always reports one without an operator or, from PHPUnit 12.5, incomplete: PHPStan needs phpstan-deprecation-rules or bleeding edge for some of these.';

    /**
     * Rule => the identifiers it reports, the `mago analyze` codes, the `mago lint` rules, and what sets
     * them apart, as tests/Fixtures/phpstan-phpunit shows; null when nothing does. The parameter
     * that turns a rule on has its name.
     *
     * @var array<string, array{list<string>, list<string>, list<string>, string|null}>
     */
    private const array RULES = [
        'AssertSameBooleanExpectedRule' => [['phpunit.assertTrue', 'phpunit.assertFalse'], [], ['phpunit/use-specific-assertions'], self::SPECIFIC_NOTE],
        'AssertSameNullExpectedRule' => [['phpunit.assertNull'], [], ['phpunit/use-specific-assertions'], self::SPECIFIC_NOTE],
        'AssertSameWithCountRule' => [['phpunit.assertCount'], ['phpunit/assert-same-count'], [], null],
        'AssertEqualsIsDiscouragedRule' => [['phpunit.assertEquals'], [], ['phpunit/strict-assertions', 'phpunit/use-specific-assertions'], 'A `mago lint` rule: it checks test methods only, and reports a call with a literal, whatever the other value\'s type; PHPStan reports two scalars of the same type.'],
        'AssertEmptyIsDiscouragedRule' => [['phpunit.assertEmpty'], [], ['phpunit/no-assert-empty'], 'A `mago lint` rule: it does not check a class without a parent.'],
        'ClassCoversExistsRule' => [['phpunit.covers', 'phpunit.coversClass', 'phpunit.coversMethod', 'phpunit.coversInterface', 'phpunit.coversDuplicate'], ['phpunit/invalid-covers', 'phpunit/annotation-without-value'], [], self::COVERS_NOTE],
        'ClassMethodCoversExistsRule' => [['phpunit.covers', 'phpunit.coversClass', 'phpunit.coversMethod', 'phpunit.coversInterface', 'phpunit.coversDuplicate'], ['phpunit/invalid-covers', 'phpunit/redundant-covers', 'phpunit/annotation-without-value'], [], self::COVERS_NOTE],
        'MockMethodCallRule' => [['phpunit.mockMethod'], ['phpunit/mock-undefined-method'], [], 'Mago also reports a final, private or protected method, and the ones given to `onlyMethods()`; not a double whose class it cannot follow, such as a builder another method returns.'],
        'NoMissingSpaceInClassAnnotationRule' => [['phpunit.invalidPhpDoc'], ['phpunit/annotation-without-value'], [], self::ANNOTATION_NOTE],
        'NoMissingSpaceInMethodAnnotationRule' => [['phpunit.invalidPhpDoc'], ['phpunit/annotation-without-value'], [], self::ANNOTATION_NOTE],
        'ShouldCallParentMethodsRule' => [['phpunit.callParent'], ['phpunit/missing-parent-call'], [], null],
        'DataProviderDeclarationRule' => [['phpunit.dataProviderClass', 'phpunit.dataProviderMethod', 'phpunit.dataProviderPublic', 'phpunit.dataProviderStatic'], ['phpunit/invalid-data-provider'], [], 'Mago reports every provider PHPUnit cannot use: one that is not static, which PHPStan reports with phpstan-deprecation-rules only, or takes arguments. It reads annotations on PHPUnit 10 and 11 only.'],
        'DataProviderDataRule' => [['argument.type', 'arguments.count', 'argument.missing', 'argument.unknown'], ['phpunit/data-provider-mismatch'], [], 'Mago follows PHPUnit\'s own rules to pass a data set: a value too many is reported from PHPUnit 12.5, and an empty data set, `[]`, is not reported.'],
        'EmptyDataProviderRule' => [['phpunit.dataProviderEmpty'], ['phpunit/invalid-data-provider'], [], 'Mago reports the empty data set, PHPStan the provider; the code also covers the other providers PHPUnit cannot use.'],
        'AttributeRequiresPhpVersionRule' => [['phpunit.attributeRequiresPhpVersion'], ['phpunit/requires-without-operator', 'phpunit/incomplete-requires-version'], [], self::VERSION_NOTE],
        'ClassAttributeRequiresPhpVersionRule' => [['phpunit.attributeRequiresPhpVersion'], ['phpunit/requires-without-operator', 'phpunit/incomplete-requires-version'], [], self::VERSION_NOTE],
    ];

    /** What PHPStan itself reports with phpstan-phpunit's types: identifier => the level it starts at, and mago-phpunit's code. */
    private const array TYPES = [
        'method.notFound' => [2, 'phpunit/mock-call-on-plain-type'],
        'function.alreadyNarrowedType' => [4, 'phpunit/redundant-assertion'],
        'method.alreadyNarrowedType' => [4, 'phpunit/redundant-assertion'],
        'staticMethod.alreadyNarrowedType' => [4, 'phpunit/redundant-assertion'],
    ];

    /** The name of a provider in another case: checkFunctionNameCase, a part of DataProviderDeclarationRule. */
    private const string NAME_CASE = 'phpunit/data-provider-name-case';

    /** Every `mago analyze` code of mago-phpunit: Mago does not list an extension's codes. */
    private const array CODES = [
        'phpunit/annotation-without-value',
        'phpunit/assert-same-count',
        'phpunit/data-provider-mismatch',
        'phpunit/dependency-mismatch',
        'phpunit/incomplete-requires-version',
        'phpunit/invalid-covers',
        'phpunit/invalid-data-provider',
        'phpunit/invalid-dependency',
        'phpunit/invalid-hook-method',
        'phpunit/missing-parent-call',
        'phpunit/mock-added-method-exists',
        'phpunit/mock-call-on-plain-type',
        'phpunit/mock-call-order',
        'phpunit/mock-invalid-intersection',
        'phpunit/mock-invalid-return',
        'phpunit/mock-undefined-method',
        'phpunit/non-public-test',
        'phpunit/prophecy-invalid-double',
        'phpunit/prophecy-invalid-return',
        'phpunit/prophecy-invalid-setup',
        'phpunit/prophecy-named-argument',
        'phpunit/prophecy-token-mismatch',
        'phpunit/prophecy-union',
        'phpunit/prophecy-unknown-type',
        'phpunit/redundant-assertion',
        'phpunit/redundant-covers',
        'phpunit/requires-without-operator',
    ];

    /** The `mago lint` rules mago-phpunit turns on by itself. */
    private const array LINT_DEFAULTS = ['phpunit/assertion-style-static', 'phpunit/strict-assertions', 'phpunit/use-specific-assertions'];

    /**
     * @param list<string> $rules     the phpstan-phpunit rules the configuration runs, without their namespace
     * @param bool         $nameCase  whether PHPStan checks the case of a provider's name
     */
    private function __construct(
        private array $rules,
        private bool $nameCase,
        private ?int $level,
        private ?string $worker,
    ) {
    }

    public static function of(Parameters $parameters, ?BridgeListing $listing, ?string $worker): ?self
    {
        if (null === $parameters->phpunit) {
            return null;
        }

        $rules = array_values(array_filter(
            array_keys(self::RULES),
            static fn (string $rule): bool => ($parameters->phpunit[lcfirst(substr($rule, 0, -\strlen('Rule')))] ?? false)
                && (null === $listing || isset($listing->skipped[self::RULES_NAMESPACE.$rule])),
        ));

        return new self($rules, $parameters->checkFunctionNameCase && \in_array('DataProviderDeclarationRule', $rules, true), $parameters->level, $worker);
    }

    public static function workerFile(): string
    {
        return 'friendsofmago/mago-phpunit/resources/worker.php';
    }

    public static function codesFor(string $identifier): array
    {
        $codes = isset(self::TYPES[$identifier]) ? [self::TYPES[$identifier][1]] : [];
        foreach (self::RULES as [$identifiers, $analyzer]) {
            if (\in_array($identifier, $identifiers, true)) {
                $codes = [...$codes, ...$analyzer];
            }
        }

        return array_values(array_unique($codes));
    }

    public static function lintRulesFor(string $identifier): array
    {
        $rules = 'method.nameCase' === $identifier ? [self::NAME_CASE] : [];
        foreach (self::RULES as [$identifiers, , $lint]) {
            if (\in_array($identifier, $identifiers, true)) {
                $rules = [...$rules, ...$lint];
            }
        }

        return array_values(array_unique($rules));
    }

    /**
     * PHPStan reports a tag on the class or method it documents, and an empty provider on its declaration.
     */
    public static function subject(Finding $finding): ?string
    {
        $phpstan = str_starts_with($finding->check, 'phpunit.');
        if (!$phpstan && !str_starts_with($finding->check, 'phpunit/')) {
            return null;
        }

        $patterns = $phpstan ? [
            '/^@covers value (?<value>\S+) references/',
            '/^Class already @covers (?<value>\S+) so/',
            '/^@dataProvider (?<value>\S+) related/',
            '/^Data provider method (?<value>\w+)\(\) provides no/',
            '/^Annotation "@\S+" is invalid, "(?<value>@\w+)" should/',
            '/^(?<value>@covers) value does not specify/',
        ] : [
            '/^@covers (?<value>[^\s]+) (?:doesn\'t name|names)/',
            '/^The class already has @covers (?<value>\S+),/',
            '/^The (?:class of the )?data provider (?<value>\S+)\(\)/',
            '/^(?<value>@\w+) must be followed/',
        ];
        foreach ($patterns as $pattern) {
            if (1 === preg_match($pattern, $finding->message, $matches)) {
                return $finding->file.' '.$matches['value'];
            }
        }

        return null;
    }

    public static function recommendation(): string
    {
        return '`phpstan/phpstan-phpunit`: without friendsofmago/mago-phpunit, Mago has neither its rules nor the types it gives mocks and assertions.';
    }

    public function translations(): array
    {
        $translations = [];
        foreach ($this->rules as $rule) {
            [, $codes, $lint, $note] = self::RULES[$rule];
            if (null === $this->worker) {
                $translations[] = Translation::missing(self::RULES_NAMESPACE.$rule, \sprintf('`%s` checks it: install friendsofmago/mago-phpunit as a dev dependency and migrate again.', implode('`, `', [...$codes, ...$lint])));

                continue;
            }
            $notes = null === $note ? [] : [$note];
            if ('DataProviderDeclarationRule' === $rule && $this->nameCase) {
                $notes[] = 'The case of the name is a `mago lint` rule, `'.self::NAME_CASE.'`.';
            }
            $translations[] = new Translation(
                self::RULES_NAMESPACE.$rule,
                null === $note ? Status::Equivalent : Status::Approximate,
                lintRules: array_fill_keys($lint, self::ENABLED),
                analyzerCodes: $codes,
                notes: $notes,
            );
        }

        return $translations;
    }

    public function ignoredCodes(): array
    {
        if (null === $this->worker) {
            return [];
        }

        $used = array_merge(...array_map(static fn (string $rule): array => self::RULES[$rule][1], $this->rules));
        foreach (self::TYPES as [$level, $code]) {
            if (null !== $this->level && $this->level >= $level) {
                $used[] = $code;
            }
        }

        return array_values(array_diff(self::CODES, $used));
    }

    public function lintDefaults(): array
    {
        if (null === $this->worker) {
            return [];
        }

        $used = $this->lintRules();

        return array_fill_keys(array_values(array_diff(self::LINT_DEFAULTS, $used)), ['enabled' => false])
            + ($this->nameCase ? [self::NAME_CASE => self::ENABLED] : []);
    }

    public function differences(): array
    {
        if (null === $this->worker) {
            return [];
        }

        $differences = [\sprintf('mago-phpunit\'s %d other checks, which phpstan-phpunit does not have with this configuration (mock return values, Prophecy, test dependencies…), are ignored too: remove a `phpunit/` code from `[analyzer] ignore` to turn it on.', \count($this->ignoredCodes()))];
        if ([] !== $this->lintRules() || $this->nameCase) {
            $differences[] = 'Some of phpstan-phpunit\'s rules are `mago lint` rules in mago-phpunit: run `mago lint` along with `mago analyze`.';
        }

        return $differences;
    }

    public function host(callable $path, ?string $workingDirectory): ?array
    {
        if (null === $this->worker) {
            return null;
        }

        // The command mago-phpunit documents.
        $host = ['command' => ['php', '-d', 'xdebug.mode=off', '-d', 'pcov.enabled=0', $this->worker], 'environment' => []];
        if (null !== $workingDirectory) {
            $host['workingDirectory'] = $workingDirectory;
        }

        return $host;
    }

    /**
     * @return list<string>
     */
    private function lintRules(): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (string $rule): array => self::RULES[$rule][2], $this->rules))));
    }
}
