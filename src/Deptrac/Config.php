<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

/**
 * The parts of a Deptrac configuration a migration reads.
 */
final readonly class Config
{
    /**
     * @param string                                         $file            the configuration file
     * @param string                                         $baseDirectory   what Deptrac resolves paths against: the configuration's directory
     * @param list<string>                                   $paths           as written, relative to $baseDirectory
     * @param list<string>                                   $excludePatterns regular expressions matched against file paths
     * @param array<string, list<array<array-key, mixed>>>   $layers          collector configurations, by layer name, in declaration order
     * @param array<string, list<string>>                    $ruleset         the layers each layer may depend on; a leading + inherits that layer's own
     * @param array<string, list<string>>                    $skipViolations  dependencies Deptrac lets a class have, by class
     * @param list<string>                                   $types           the analyser's dependency emitter types
     */
    public function __construct(
        public string $file,
        public string $baseDirectory,
        public array $paths,
        public array $excludePatterns,
        public array $layers,
        public array $ruleset,
        public array $skipViolations,
        public array $types,
    ) {
    }

    public function absolute(string $path): string
    {
        $absolute = str_starts_with($path, '/') ? $path : $this->baseDirectory.'/'.$path;

        return realpath($absolute) ?: throw new \InvalidArgumentException(\sprintf('The Deptrac path %s does not exist.', $path));
    }

    /**
     * @return list<string> the layers $layer may depend on, its inherited ones included, as Deptrac resolves them
     */
    public function allowedLayers(string $layer): array
    {
        return array_values(array_unique($this->transitiveAllowedLayers($layer, [])));
    }

    /**
     * @param list<string> $visited
     *
     * @return list<string>
     */
    private function transitiveAllowedLayers(string $layer, array $visited): array
    {
        if (\in_array($layer, $visited, true)) {
            throw new \InvalidArgumentException(\sprintf('The Deptrac ruleset inherits circularly: %s.', implode(' -> ', [...$visited, $layer])));
        }

        $allowed = [];
        foreach ($this->ruleset[$layer] ?? [] as $entry) {
            if (str_starts_with($entry, '+')) {
                $entry = ltrim($entry, '+');
                $allowed = [...$allowed, ...$this->transitiveAllowedLayers($entry, [...$visited, $layer])];
            }
            $allowed[] = $entry;
        }

        return $allowed;
    }
}
