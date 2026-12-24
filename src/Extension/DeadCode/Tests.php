<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\Codebase;
use Mago\Sdk\Analyzer\Metadata\MemberIdentifier;
use Mago\Sdk\Analyzer\ReferenceOrigin;

/**
 * Leaves out what the tests use of the application: a method only its test calls is dead.
 */
final class Tests
{
    /** @var list<string> */
    private readonly array $paths;

    /** @var array<string, string> */
    private array $functions = [];

    /**
     * @param list<string>|null $paths Composer's `autoload-dev` when null
     */
    public function __construct(
        ?array $paths,
        private readonly Codebase $codebase,
        private readonly Project $project,
    ) {
        $root = (string) getcwd().'/';
        $this->paths = array_map(static fn (string $path): string => rtrim(str_starts_with($path, $root) ? substr($path, \strlen($root)) : $path, '/'), $paths ?? self::autoloadDev());
    }

    public function ignoresFrom(ReferenceOrigin $source, string $target): bool
    {
        $symbol = $source->symbol;
        $file = $source->file;
        if (null !== $symbol) {
            $class = $this->project->classes[strtolower($symbol instanceof MemberIdentifier ? $symbol->class : $symbol)] ?? null;
            $file = null === $class && \is_string($symbol) ? $this->functions[$symbol] ??= (string) $this->codebase->getFunction($symbol)?->location->file : $class?->location->file;
        }

        return null !== $file && $this->ignores($file, $target);
    }

    /**
     * @param string $target a member's key
     */
    public function ignores(string $file, string $target): bool
    {
        $class = substr($target, strpos($target, ' ') + 1, strpos($target, '::') - strpos($target, ' ') - 1);

        return $this->isTest($file) && !$this->isTest((string) ($this->project->classes[$class] ?? null)?->location->file);
    }

    private function isTest(string $file): bool
    {
        foreach ($this->paths as $path) {
            if ($file === $path || str_starts_with($file, $path.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function autoloadDev(): array
    {
        /** @var array{autoload-dev?: array<string, array<string|int, string|list<string>>>} $composer */
        $composer = is_file('composer.json') ? json_decode((string) file_get_contents('composer.json'), true) ?? [] : [];
        $paths = [];
        foreach (array_intersect_key($composer['autoload-dev'] ?? [], ['psr-0' => 1, 'psr-4' => 1, 'files' => 1, 'classmap' => 1]) as $autoload) {
            foreach ($autoload as $entry) {
                $paths = [...$paths, ...(array) $entry];
            }
        }

        return array_values(array_filter($paths, static fn (string $path): bool => '' !== $path));
    }
}
