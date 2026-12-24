<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

/**
 * dead-code-detector's parameters the plugin follows, as the extension host's environment carries them.
 */
final readonly class Settings
{
    /**
     * @param list<string>        $ignored           the codes of what is not looked for
     * @param bool                $separate          whether a member only dead code uses is reported on its own, and not with the first one
     * @param bool                $ignoreMixed       whether an access on `mixed` uses no member, instead of every one of that name
     * @param bool                $ignoreTests       whether the tests' use of the application counts for nothing
     * @param list<string>|null   $testPaths         where the tests are; Composer's `autoload-dev` when null
     * @param array<string, bool> $providers         the frameworks turned on or off; the others are on when their classes exist
     * @param list<string>        $containerXmlPaths Symfony's compiled containers
     * @param string|null         $configDir         Symfony's configuration; `config` when null
     * @param string|null         $composerJson      whose scripts use the project; `composer.json` when null
     * @param list<string>        $paths             what a whole analysis covers: nothing is reported when Mago analyses only a part of it
     * @param list<string>        $includes          what Mago only reads inside these paths
     */
    public function __construct(
        public array $ignored = [],
        public bool $separate = false,
        public bool $ignoreMixed = false,
        public bool $ignoreTests = false,
        public ?array $testPaths = null,
        public array $providers = [],
        public array $containerXmlPaths = [],
        public ?string $configDir = null,
        public ?string $composerJson = null,
        public array $paths = [],
        public array $includes = [],
    ) {
    }

    /**
     * @param callable(string): string $path
     */
    public function withPaths(callable $path): self
    {
        return new self(
            $this->ignored,
            $this->separate,
            $this->ignoreMixed,
            $this->ignoreTests,
            null === $this->testPaths ? null : array_map($path, $this->testPaths),
            $this->providers,
            array_map($path, $this->containerXmlPaths),
            null === $this->configDir ? null : $path($this->configDir),
            null === $this->composerJson ? null : $path($this->composerJson),
            array_map($path, $this->paths),
            array_map($path, $this->includes),
        );
    }

    /** Only what differs from the defaults. */
    public function encode(): string
    {
        return json_encode((object) array_filter(get_object_vars($this), static fn (mixed $value): bool => null !== $value && false !== $value && [] !== $value), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    public static function decode(string $json): self
    {
        /** @var array{ignored?: list<string>, separate?: bool, ignoreMixed?: bool, ignoreTests?: bool, testPaths?: list<string>, providers?: array<string, bool>, containerXmlPaths?: list<string>, configDir?: string, composerJson?: string, paths?: list<string>, includes?: list<string>} $settings */
        $settings = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return new self(...$settings);
    }
}
