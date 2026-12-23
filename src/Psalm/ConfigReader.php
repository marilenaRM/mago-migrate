<?php

declare(strict_types=1);

namespace MagoMigrate\Psalm;

/**
 * Reads a psalm.xml, its XIncludes resolved, the way Psalm 7 does.
 */
final class ConfigReader
{
    private const array LEVELS = ['error', 'info', 'suppress'];

    /** Elements whose content the Config holds. */
    private const array READ = ['projectFiles', 'extraFiles', 'issueHandlers', 'ignoreExceptions', 'forbiddenFunctions', 'unsuppressibleIssues', 'plugins'];

    public function read(string $file): Config
    {
        $path = realpath($file);
        if (false === $path || !is_file($path)) {
            throw new \InvalidArgumentException(\sprintf('%s does not exist.', $file));
        }
        $root = $this->root($path);

        $options = [];
        foreach ($root->attributes as $attribute) {
            if (\in_array($attribute->value, ['true', '1', 'false', '0'], true)) {
                $options[(string) $attribute->localName] = \in_array($attribute->value, ['true', '1'], true);
            }
        }
        $directory = $options['resolveFromConfigFile'] ?? true ? \dirname($path) : (string) getcwd();

        $level = $root->hasAttribute('errorLevel') ? (int) $root->getAttribute('errorLevel') : Config::DEFAULT_LEVEL;
        if ($level < 1 || $level > 8) {
            throw new \InvalidArgumentException(\sprintf('Invalid errorLevel "%s": Psalm\'s levels go from 1 to 8.', $root->getAttribute('errorLevel')));
        }

        $projectPaths = $ignoredPaths = $extraPaths = [];
        foreach ($this->children($root, 'projectFiles') as $projectFiles) {
            $projectPaths = [...$projectPaths, ...$this->paths($projectFiles, $directory)];
            foreach ($this->children($projectFiles, 'ignoreFiles') as $ignoreFiles) {
                $ignoredPaths = [...$ignoredPaths, ...$this->paths($ignoreFiles, $directory)];
            }
        }
        foreach ($this->children($root, 'extraFiles') as $extraFiles) {
            $extraPaths = [...$extraPaths, ...$this->paths($extraFiles, $directory)];
        }

        $classes = $hierarchies = [];
        foreach ($this->children($root, 'ignoreExceptions') as $exceptions) {
            foreach ($this->children($exceptions) as $exception) {
                if (\in_array($exception->getAttribute('onlyGlobalScope'), ['true', '1'], true)) {
                    continue;
                }
                $name = ltrim($exception->getAttribute('name'), '\\');
                if ('classAndDescendants' === $exception->localName) {
                    $hierarchies[] = $name;
                } else {
                    $classes[] = $name;
                }
            }
        }

        $otherElements = [];
        foreach ($this->children($root) as $element) {
            $name = (string) $element->localName;
            if (!\in_array($name, self::READ, true) && [] !== $this->children($element)) {
                $otherElements[] = $name;
            }
        }

        return new Config(
            $directory,
            $level,
            $options,
            $this->handlers($root, $directory),
            array_values(array_unique($projectPaths)),
            array_values(array_unique($ignoredPaths)),
            array_values(array_unique($extraPaths)),
            $root->hasAttribute('phpVersion') ? $root->getAttribute('phpVersion') : null,
            $classes,
            $hierarchies,
            array_map(static fn (string $name): string => strtolower(ltrim($name, '\\')), $this->names($root, 'forbiddenFunctions')),
            $this->names($root, 'unsuppressibleIssues'),
            $this->names($root, 'plugins'),
            array_values(array_unique($otherElements)),
            $root->hasAttribute('errorBaseline') ? $root->getAttribute('errorBaseline') : null,
        );
    }

    private function root(string $path): \DOMElement
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$document->load($path, \LIBXML_NONET)) {
                $error = libxml_get_last_error();

                throw new \InvalidArgumentException(\sprintf('%s is not valid XML: %s', $path, false === $error ? 'unknown error' : trim($error->message)));
            }
            $document->xinclude(\LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $root = $document->documentElement;
        if (null === $root || 'psalm' !== $root->localName) {
            throw new \InvalidArgumentException(\sprintf('%s is not a Psalm configuration: its root element is not <psalm>.', $path));
        }

        return $root;
    }

    /**
     * @return array<string, IssueHandler>
     */
    private function handlers(\DOMElement $root, string $directory): array
    {
        $handlers = [];
        foreach ($this->children($root, 'issueHandlers') as $issueHandlers) {
            foreach ($this->children($issueHandlers) as $element) {
                $issue = 'PluginIssue' === $element->localName ? $element->getAttribute('name') : (string) $element->localName;
                $pathLevels = $references = [];
                foreach ($this->children($element, 'errorLevel') as $errorLevel) {
                    $level = $this->level($errorLevel->getAttribute('type'), $issue);
                    $paths = $this->paths($errorLevel, $directory);
                    if ([] !== $paths) {
                        $pathLevels[] = new PathLevel($level, $paths);
                    }
                    foreach ($this->children($errorLevel) as $child) {
                        if (str_starts_with((string) $child->localName, 'referenced')) {
                            $references[] = $child->getAttribute('name');
                        }
                    }
                }
                $hasLevel = $element->hasAttribute('errorLevel');
                $handler = new IssueHandler($hasLevel ? $this->level($element->getAttribute('errorLevel'), $issue) : IssueHandler::ERROR, $pathLevels, $references);
                $handlers[$issue] = isset($handlers[$issue]) ? $handlers[$issue]->merge($handler, $hasLevel) : $handler;
            }
        }

        return $handlers;
    }

    private function level(string $level, string $issue): string
    {
        return \in_array($level, self::LEVELS, true) ? $level : throw new \InvalidArgumentException(\sprintf('Unexpected error level "%s" for %s.', $level, $issue));
    }

    /**
     * @return list<string> the `name`, `class` or `filename` of what the elements of that name hold
     */
    private function names(\DOMElement $root, string $element): array
    {
        $names = [];
        foreach ($this->children($root, $element) as $parent) {
            foreach ($this->children($parent) as $child) {
                foreach (['name', 'class', 'filename'] as $attribute) {
                    if ($child->hasAttribute($attribute)) {
                        $names[] = $child->getAttribute($attribute);

                        break;
                    }
                }
            }
        }

        return $names;
    }

    /**
     * @return list<string> the `<directory>` and `<file>` elements' paths, absolute, wildcards expanded
     */
    private function paths(\DOMElement $element, string $directory): array
    {
        $paths = [];
        foreach ($this->children($element) as $child) {
            if (!\in_array($child->localName, ['directory', 'file'], true)) {
                continue;
            }
            $name = $child->getAttribute('name');
            $path = str_starts_with($name, '/') ? $name : $directory.'/'.$name;
            if (str_contains($name, '*')) {
                $paths = [...$paths, ...$this->expand($path, 'directory' === $child->localName)];

                continue;
            }
            // A path that does not exist, such as a vendor directory not installed yet, stays as written.
            $paths[] = realpath($path) ?: rtrim($path, '/');
        }

        return $paths;
    }

    /**
     * Psalm's wildcards: `*` stays within a directory, `**` crosses them.
     *
     * @return list<string>
     */
    private function expand(string $pattern, bool $directories): array
    {
        $pattern = (string) preg_replace('#(/\*\*)+/?$#', '', $pattern);
        if (!str_contains($pattern, '*')) {
            return [realpath($pattern) ?: $pattern];
        }

        $start = realpath(\dirname(substr($pattern, 0, (int) strpos($pattern, '*')).'x'));
        if (false === $start) {
            return [];
        }
        // The part before the first wildcard is resolved, as the paths found under it are.
        $rest = substr($pattern, \strlen(\dirname(substr($pattern, 0, (int) strpos($pattern, '*')).'x')) + 1);
        $regex = '#^'.strtr(preg_quote(rtrim($rest, '/'), '#'), ['\*\*/' => '(?:.*/)?', '\*\*' => '.*', '\*' => '[^/]*']).'$#';

        $paths = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($start, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST, \RecursiveIteratorIterator::CATCH_GET_CHILD);
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isDir() === $directories && 1 === preg_match($regex, substr($file->getPathname(), \strlen(rtrim($start, '/')) + 1))) {
                $paths[] = $file->getPathname();
            }
        }
        sort($paths);

        return $paths;
    }

    /**
     * @return list<\DOMElement>
     */
    private function children(\DOMElement $element, ?string $name = null): array
    {
        $children = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement && (null === $name || $name === $child->localName)) {
                $children[] = $child;
            }
        }

        return $children;
    }
}
