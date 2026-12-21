<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

use Symfony\Component\Yaml\Yaml;

/**
 * Reads a Deptrac YAML configuration: its `deptrac:` section, or the `parameters:` and
 * top-level keys of an older depfile, with their imports and parameters.
 */
final class ConfigReader
{
    /** Deptrac's analyser types when the configuration sets none. */
    public const array DEFAULT_TYPES = ['class', 'function'];

    public function read(string $file): Config
    {
        $path = realpath($file);
        if (false === $path || !is_file($path)) {
            throw new \InvalidArgumentException(\sprintf('%s does not exist.', $file));
        }
        if (!str_ends_with($path, '.yaml') && !str_ends_with($path, '.yml')) {
            throw new \InvalidArgumentException(\sprintf('%s is not a YAML configuration: only deptrac.yaml files are read, not deptrac.php ones.', $file));
        }

        $settings = $this->settings($path, []);
        $baseDirectory = \dirname($path);
        $parameters = ['%projectDirectory%' => $baseDirectory, '%depfileDirectory%' => $baseDirectory, '%currentWorkingDirectory%' => (string) getcwd()];
        foreach ($settings['parameters'] as $name => $value) {
            if (\is_scalar($value)) {
                $parameters['%'.$name.'%'] = (string) $value;
            }
        }
        /** @var array<string, array<array-key, mixed>> $settings */
        $settings = $this->substitute($settings, $parameters);

        $layers = [];
        foreach ($settings['layers'] as $layer) {
            if (!\is_array($layer) || !\is_string($layer['name'] ?? null)) {
                throw new \InvalidArgumentException(\sprintf('%s has a layer without a name.', $file));
            }
            $layers[$layer['name']] = array_values(array_filter((array) ($layer['collectors'] ?? []), \is_array(...)));
        }

        $ruleset = [];
        foreach ($settings['ruleset'] as $layer => $allowed) {
            $ruleset[(string) $layer] = array_values(array_map(strval(...), array_filter((array) $allowed, \is_string(...))));
        }

        $skipViolations = [];
        foreach ($settings['skip_violations'] as $class => $dependencies) {
            $skipViolations[(string) $class] = array_values(array_map(strval(...), array_filter((array) $dependencies, \is_string(...))));
        }

        return new Config(
            $path,
            $baseDirectory,
            $this->strings($settings['paths']),
            $this->strings($settings['exclude_files']),
            $layers,
            $ruleset,
            $skipViolations,
            [] === $settings['types'] ? self::DEFAULT_TYPES : $this->strings($settings['types']),
        );
    }

    /**
     * Imported files first, the importing file's settings after them: lists are appended, maps merged.
     *
     * @param list<string> $visited
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function settings(string $file, array $visited): array
    {
        if (\in_array($file, $visited, true)) {
            throw new \InvalidArgumentException(\sprintf('%s imports itself.', $file));
        }

        $document = $this->map(Yaml::parseFile($file));
        $parameters = $this->map($document['parameters'] ?? null);
        $section = match (true) {
            \is_array($document['deptrac'] ?? null) => $this->map($document['deptrac']),
            \is_array($parameters['layers'] ?? null) => $parameters,
            default => $document,
        };

        $settings = ['parameters' => [], 'paths' => [], 'exclude_files' => [], 'layers' => [], 'ruleset' => [], 'skip_violations' => [], 'types' => []];
        foreach ((array) ($document['imports'] ?? []) as $import) {
            $import = \is_array($import) ? ($import['resource'] ?? null) : $import;
            if (!\is_string($import)) {
                continue;
            }
            $imported = str_starts_with($import, '/') ? $import : \dirname($file).'/'.$import;
            $importedPath = realpath($imported) ?: throw new \InvalidArgumentException(\sprintf('%s imports %s, which does not exist.', $file, $import));
            $settings = $this->merge($settings, $this->settings($importedPath, [...$visited, $file]));
        }

        return $this->merge($settings, [
            'parameters' => $section === $parameters ? [] : $parameters,
            'paths' => (array) ($section['paths'] ?? []),
            'exclude_files' => (array) ($section['exclude_files'] ?? []),
            'layers' => (array) ($section['layers'] ?? []),
            'ruleset' => (array) ($section['ruleset'] ?? []),
            'skip_violations' => (array) ($section['skip_violations'] ?? []),
            'types' => (array) ($this->map($section['analyser'] ?? null)['types'] ?? []),
        ]);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function map(mixed $value): array
    {
        return \is_array($value) ? $value : [];
    }

    /**
     * Lists are appended (spreading renumbers their keys), maps merged.
     *
     * @param array<string, array<array-key, mixed>> $base
     * @param array<string, array<array-key, mixed>> $overrides
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function merge(array $base, array $overrides): array
    {
        foreach ($overrides as $key => $value) {
            $base[$key] = [...$base[$key] ?? [], ...$value];
        }

        return $base;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function substitute(mixed $value, array $parameters): mixed
    {
        if (\is_string($value)) {
            return strtr($value, $parameters);
        }
        if (\is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->substitute($item, $parameters), $value);
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return list<string>
     */
    private function strings(array $values): array
    {
        return array_values(array_map(strval(...), array_filter($values, \is_string(...))));
    }
}
