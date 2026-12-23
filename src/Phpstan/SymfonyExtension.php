<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Finding;

/**
 * phpstan/phpstan-symfony in Mago: friendsofmago/mago-symfony gives Mago Symfony's types and
 * checks what phpstan-symfony's rules check. Written as an extension host when the project has it.
 */
final readonly class SymfonyExtension implements MagoCounterpart
{
    public const string EXTENSION_HOST = 'symfony';

    private const string RULES_NAMESPACE = 'PHPStan\Rules\Symfony\\';

    private const string PRIVATE_SERVICE = 'symfony/private-service-access';
    private const string UNKNOWN_SERVICE = 'symfony/unknown-service-id';
    private const string UNKNOWN_ARGUMENT = 'symfony/unknown-console-argument';
    private const string UNKNOWN_OPTION = 'symfony/unknown-console-option';
    private const string INVALID_DEFINITION = 'symfony/invalid-console-input-definition';

    /** What PHPStan reports as an unknown method, from level 2. */
    private const string INVALID_ROOT_NODE = 'symfony-tree-builder-root/invalid-root-node-method';

    private const string PRIVATE_NOTE = 'Mago checks `get()` on Symfony\'s own container, PHPStan on any PSR-11 one; PHPStan checks none in a service subscriber, such as an `AbstractController`, nor in a `KernelTestCase`, where Mago reports some.';
    private const string UNKNOWN_NOTE = 'Mago checks `get()` on Symfony\'s own container, PHPStan on any PSR-11 one. Mago also reports a `get()` guarded by `has()`, and does not report one told to return null. Needs `symfony.containerXmlPath`.';
    private const string CONSOLE_NOTE = 'Mago reads `configure()`; PHPStan asks the application `consoleApplicationLoader` returns, and checks nothing without one.';
    private const string DEFINITION_NOTE = 'Mago reports what Symfony rejects at runtime: a default on a required argument or on `VALUE_NONE` too, but not a `float` default nor the types inside an array.';

    /** Rule => the PHPStan identifier it reports, the Mago code, and what sets them apart, as tests/Fixtures/phpstan-symfony shows. */
    private const array RULES = [
        'ContainerInterfacePrivateServiceRule' => ['symfonyContainer.privateService', self::PRIVATE_SERVICE, self::PRIVATE_NOTE],
        'ContainerInterfaceUnknownServiceRule' => ['symfonyContainer.serviceNotFound', self::UNKNOWN_SERVICE, self::UNKNOWN_NOTE],
        'UndefinedArgumentRule' => ['symfonyConsole.argumentNotFound', self::UNKNOWN_ARGUMENT, self::CONSOLE_NOTE],
        'UndefinedOptionRule' => ['symfonyConsole.optionNotFound', self::UNKNOWN_OPTION, self::CONSOLE_NOTE],
        'InvalidArgumentDefaultValueRule' => ['argument.type', self::INVALID_DEFINITION, self::DEFINITION_NOTE],
        'InvalidOptionDefaultValueRule' => ['argument.type', self::INVALID_DEFINITION, self::DEFINITION_NOTE],
    ];

    /**
     * @param list<string> $rules the phpstan-symfony rules the configuration runs, without their namespace
     */
    private function __construct(
        private array $rules,
        private ?string $containerXmlPath,
        private ?int $level,
        private ?string $worker,
    ) {
    }

    public static function of(Parameters $parameters, ?BridgeListing $listing, ?string $worker): ?self
    {
        if (!$parameters->symfony) {
            return null;
        }

        $rules = array_keys(self::RULES);
        if (null !== $listing) {
            $rules = array_values(array_filter($rules, static fn (string $rule): bool => isset($listing->skipped[self::RULES_NAMESPACE.$rule])));
        }

        return new self($rules, $parameters->symfonyContainerXmlPath, $parameters->level, $worker);
    }

    public static function workerFile(): string
    {
        return 'friendsofmago/mago-symfony/resources/worker.php';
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
        return '`phpstan/phpstan-symfony`: without friendsofmago/mago-symfony, Mago has neither its rules nor the types it gives Symfony\'s container, console and forms.';
    }

    public function translations(): array
    {
        $translations = [];
        foreach ($this->rules as $rule) {
            [, $code, $note] = self::RULES[$rule];
            $translations[] = null === $this->worker
                ? Translation::missing(self::RULES_NAMESPACE.$rule, \sprintf('`%s` checks it: install friendsofmago/mago-symfony as a dev dependency and migrate again.', $code))
                : new Translation(self::RULES_NAMESPACE.$rule, Status::Approximate, analyzerCodes: [$code], notes: [$note]);
        }

        return $translations;
    }

    public function ignoredCodes(): array
    {
        if (null === $this->worker) {
            return [];
        }

        $used = array_map(static fn (string $rule): string => self::RULES[$rule][1], $this->rules);
        // Off unless the host turns it on.
        $ignored = array_values(array_diff([self::PRIVATE_SERVICE, self::UNKNOWN_ARGUMENT, self::UNKNOWN_OPTION, self::INVALID_DEFINITION], $used));
        if (null === $this->level || $this->level < 2) {
            $ignored[] = self::INVALID_ROOT_NODE;
        }

        return $ignored;
    }

    public function lintDefaults(): array
    {
        return [];
    }

    public function differences(): array
    {
        return [];
    }

    public function host(callable $path, ?string $workingDirectory): ?array
    {
        if (null === $this->worker) {
            return null;
        }

        $environment = [];
        if (null !== $this->containerXmlPath) {
            $environment['MAGO_SYMFONY_CONTAINER_XML'] = $path($this->containerXmlPath);
            if (\in_array('ContainerInterfaceUnknownServiceRule', $this->rules, true)) {
                $environment['MAGO_SYMFONY_STRICT_CONTAINER_SERVICES'] = '1';
            }
        }

        // The command mago-symfony documents.
        $host = [
            'command' => ['php', '-d', 'xdebug.mode=off', '-d', 'pcov.enabled=0', '-d', 'memory_limit=512M', $this->worker],
            'environment' => $environment,
        ];
        if (null !== $workingDirectory) {
            $host['workingDirectory'] = $workingDirectory;
        }

        return $host;
    }

    public static function codesFor(string $identifier): array
    {
        $codes = [];
        foreach (self::RULES as [$reported, $code]) {
            if ($reported === $identifier) {
                $codes[] = $code;
            }
        }

        // `method.notFound` on a TreeBuilder's root node.
        return array_values(array_unique('method.notFound' === $identifier ? [self::INVALID_ROOT_NODE] : $codes));
    }
}
