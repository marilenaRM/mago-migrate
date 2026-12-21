<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

/**
 * Finds the class-likes Deptrac analyses: those declared in the PHP files under its paths,
 * the files matching an excluded pattern aside.
 */
final class SymbolScanner
{
    private const array KINDS = [\T_CLASS => Symbol::CLASS_, \T_INTERFACE => Symbol::INTERFACE, \T_TRAIT => Symbol::TRAIT, \T_ENUM => Symbol::ENUM];

    /**
     * @return array{list<Symbol>, array<string, bool>, list<string>} the symbols, whether each file found is left out by real path, and the namespaces the files declare, an empty one for a file declaring none
     */
    public function scan(Config $config): array
    {
        $symbols = [];
        $excluded = [];
        $namespaces = [];
        foreach ($this->files($config) as $file => $relative) {
            $excluded[$file] = $this->isExcluded([$file, $relative], $config->excludePatterns);
            if (!$excluded[$file]) {
                [$fileSymbols, $fileNamespaces] = $this->symbols($file);
                $symbols = [...$symbols, ...$fileSymbols];
                $namespaces += array_fill_keys($fileNamespaces, true);
            }
        }

        return [$symbols, $excluded, array_keys($namespaces)];
    }

    /**
     * @return array<string, string> the path relative to the Deptrac path it was found under, by real path, sorted
     */
    private function files(Config $config): array
    {
        $files = [];
        foreach ($config->paths as $path) {
            $absolute = $config->absolute($path);
            if (is_file($absolute)) {
                $files[$absolute] = basename($absolute);

                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($absolute, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS));
            foreach ($iterator as $entry) {
                if ($entry instanceof \SplFileInfo && $entry->isFile() && 'php' === $entry->getExtension() && !$this->inVersionControl($entry->getPathname())) {
                    $files[(string) $entry->getRealPath()] ??= substr($entry->getPathname(), \strlen($absolute) + 1);
                }
            }
        }
        ksort($files);

        return $files;
    }

    /** Deptrac's file finder skips version-control directories. */
    private function inVersionControl(string $path): bool
    {
        return 1 === preg_match('#/(\.git|\.svn|\.hg|_darcs|CVS|\.bzr)/#', $path);
    }

    /**
     * Deptrac's finder matches the patterns against the path relative to the searched
     * directory, then against the full path.
     *
     * @param list<string> $paths
     * @param list<string> $patterns
     */
    private function isExcluded(array $paths, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            foreach ($paths as $path) {
                if (1 === @preg_match($pattern, $path)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array{list<Symbol>, list<string>}
     */
    private function symbols(string $file): array
    {
        $tokens = \PhpToken::tokenize((string) file_get_contents($file));
        $tokens = array_values(array_filter($tokens, static fn (\PhpToken $token): bool => !$token->is([\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT])));
        $namespace = '';
        $symbols = [];
        $namespaces = [];
        foreach ($tokens as $index => $token) {
            if ($token->is(\T_NAMESPACE) && ($tokens[$index + 1] ?? null)?->is([\T_STRING, \T_NAME_QUALIFIED, '{', ';'])) {
                $next = $tokens[$index + 1];
                $namespace = $next->is([\T_STRING, \T_NAME_QUALIFIED]) ? $next->text : '';
                $namespaces[] = $namespace;

                continue;
            }
            $kind = self::KINDS[$token->id] ?? null;
            $name = $tokens[$index + 1] ?? null;
            $previous = $tokens[$index - 1] ?? null;
            // `Foo::class`, `new class`, and an enum's `case` aside.
            if (null === $kind || null === $name || !$name->is(\T_STRING) || $previous?->is([\T_DOUBLE_COLON, \T_NEW])) {
                continue;
            }
            $symbols[] = new Symbol(('' === $namespace ? '' : $namespace.'\\').$name->text, $kind, $file);
        }

        return [$symbols, [] === $namespaces ? [''] : $namespaces];
    }
}
