<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Extension\DeadCode\MemberKind;
use MagoMigrate\Extension\DeadCode\Settings;
use MagoMigrate\Extension\DeadCodeExtension as Plugin;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Finding;

/**
 * shipmonk/dead-code-detector in Mago: its rule reads what PHPStan's collectors gather, which the
 * bridge cannot run, so mago-migrate ships `bin/dead-code-extension`, which walks Mago's reference graph.
 */
final readonly class DeadCodeExtension implements MagoCounterpart
{
    public const string EXTENSION_HOST = 'dead-code';

    public const string RULE = 'ShipMonk\PHPStan\DeadCode\Rule\DeadCodeRule';

    /** The usage providers without a counterpart. */
    private const array NOT_PORTED = ['phpstan', 'phpat', 'phpbench', 'behat', 'eloquent', 'laravel', 'blade', 'nette', 'netteTester', 'latte'];

    /** Those that are on by default: nothing to tell about them. */
    private const array ON_BY_DEFAULT = ['apiPhpDoc', 'enum', 'vendor', 'builtin', 'reflection', 'phpstan', 'streamWrapper', 'composer'];

    private const string BRANCH_NOTE = 'Mago does not analyse a branch it finds impossible: what only such a branch uses is reported.';

    /** Identifier => the kind of member, and what sets the two tools apart, as tests/Fixtures/phpstan-dead-code shows. */
    private const array IDENTIFIERS = [
        'shipmonk.deadMethod' => [MemberKind::Method, self::BRANCH_NOTE],
        'shipmonk.deadConstant' => [MemberKind::Constant, self::BRANCH_NOTE],
        'shipmonk.deadEnumCase' => [MemberKind::EnumCase, '`from()` and `tryFrom()` use every case, even when given a literal value.'],
        'shipmonk.deadProperty.neverRead' => [MemberKind::Read, 'Appending to a property, `$this->items[] = $item`, reads it for Mago.'],
        'shipmonk.deadProperty.neverWritten' => [MemberKind::Write, self::BRANCH_NOTE],
    ];

    private function __construct(
        private Settings $settings,
        private ?string $worker,
        /** @var list<string> */
        private array $paths,
        /** @var list<string> what the mago.toml includes of them, for its types alone */
        private array $includes,
    ) {
    }

    public static function of(Parameters $parameters, ?BridgeListing $listing, ?string $worker): ?self
    {
        return null === $parameters->deadCode ? null : new self($parameters->deadCode, $worker, $parameters->paths, $parameters->excludePaths);
    }

    public static function workerFile(): string
    {
        return 'marilena/mago-migrate/bin/dead-code-extension';
    }

    public static function codesFor(string $identifier): array
    {
        return isset(self::IDENTIFIERS[$identifier]) ? [Plugin::issueCode(self::IDENTIFIERS[$identifier][0]->code())] : [];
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
        return '`shipmonk/dead-code-detector`: without mago-migrate\'s dead-code-extension, Mago reports only the private methods and properties nothing uses.';
    }

    public function translations(): array
    {
        $translations = [];
        foreach (self::IDENTIFIERS as $identifier => [$kind, $note]) {
            if (\in_array($kind->code(), $this->settings->ignored, true)) {
                continue;
            }
            $translations[] = null === $this->worker
                ? Translation::missing($identifier, 'mago-migrate\'s dead-code-extension checks it.')
                : new Translation($identifier, Status::Approximate, analyzerCodes: [Plugin::issueCode($kind->code())], notes: [$note]);
        }

        return $translations;
    }

    public function ignoredCodes(): array
    {
        return [];
    }

    public function lintDefaults(): array
    {
        return [];
    }

    public function differences(): array
    {
        if (null === $this->worker) {
            return [];
        }

        $differences = ['The project\'s own usage providers and excluders for dead-code-detector (`shipmonk.deadCode.memberUsageProvider`) are not migrated: what only they know to be used is reported.'];
        $asked = array_values(array_diff(array_intersect(array_keys(array_filter($this->settings->providers)), self::NOT_PORTED), self::ON_BY_DEFAULT));
        if ([] !== $asked) {
            $differences[] = \sprintf('dead-code-detector\'s usage providers without a counterpart: %s. What only they know to be used is reported.', implode(', ', $asked));
        }

        return $differences;
    }

    public function host(callable $path, ?string $workingDirectory): ?array
    {
        if (null === $this->worker) {
            return null;
        }

        $settings = $this->settings;
        // Only what the plugin has and what differs from its defaults.
        $providers = array_filter(
            array_diff_key($settings->providers, array_flip(self::NOT_PORTED)),
            static fn (bool $enabled, string $provider): bool => !$enabled || !\in_array($provider, self::ON_BY_DEFAULT, true),
            \ARRAY_FILTER_USE_BOTH,
        );
        $settings = new Settings($settings->ignored, $settings->separate, $settings->ignoreMixed, $settings->ignoreTests, $settings->testPaths, $providers, $settings->containerXmlPaths, $settings->configDir, $settings->composerJson, $this->paths, $this->includes);
        $host = [
            'command' => ['php', $this->worker],
            'environment' => [Plugin::VARIABLE => $settings->withPaths($path)->encode()],
        ];
        if (null !== $workingDirectory) {
            $host['workingDirectory'] = $workingDirectory;
        }

        return $host;
    }
}
