<?php

declare(strict_types=1);

namespace MagoMigrate\Arkitect;

/**
 * The class-likes and namespaces PHP files declare, read from their tokens: where phpArkitect's
 * findings, which name a class but not its file, are; which class a `mago guard` finding is in;
 * which namespaces a perimeter rule must cover.
 */
final class ClassIndex
{
    /** @var array<string, list<array{name: string, start: int, body: int, end: int}>> classes by file, start at their first attribute as phpArkitect counts it, body at their opening brace */
    private array $classes = [];

    /** @var array<string, string> file by lowercased class name */
    private array $files = [];

    /** @var array<string, true> every namespace declared, '' for the global one */
    private array $namespaces = [];

    /**
     * @param list<string> $files real paths
     */
    public function __construct(array $files)
    {
        foreach ($files as $file) {
            $this->scan($file);
        }
    }

    public function fileOf(string $class): ?string
    {
        return $this->files[strtolower(ltrim($class, '\\'))] ?? null;
    }

    /**
     * @return array{name: string, start: int, body: int, end: int}|null the innermost class-like holding the line
     */
    public function classAt(string $file, int $line): ?array
    {
        $found = null;
        foreach ($this->classes[$file] ?? [] as $class) {
            if ($class['start'] <= $line && $line <= $class['end'] && (null === $found || $class['start'] >= $found['start'])) {
                $found = $class;
            }
        }

        return $found;
    }

    /**
     * @return list<string> the namespaces that declare a class-like, sorted
     */
    public function classNamespaces(): array
    {
        $namespaces = [];
        foreach ($this->classes as $classes) {
            foreach ($classes as $class) {
                $separator = strrpos($class['name'], '\\');
                $namespaces[false === $separator ? '' : substr($class['name'], 0, $separator)] = true;
            }
        }
        $namespaces = array_map(strval(...), array_keys($namespaces));
        sort($namespaces);

        return $namespaces;
    }

    /**
     * @return list<string> every namespace with code, '' for the global one, sorted
     */
    public function namespaces(): array
    {
        $namespaces = array_map(strval(...), array_keys($this->namespaces));
        sort($namespaces);

        return $namespaces;
    }

    private function scan(string $file): void
    {
        $code = @file_get_contents($file);
        if (false === $code) {
            return;
        }
        $tokens = token_get_all($code);
        $namespace = null;
        $depth = 0;
        /** @var list<array{name: string, start: int, body: int|null, depth: int}> $open */
        $open = [];
        foreach ($tokens as $index => $token) {
            if (\is_array($token)) {
                [$id, , $line] = $token;
                if (T_NAMESPACE === $id && \is_array($tokens[$index + 1] ?? null) && T_WHITESPACE === $tokens[$index + 1][0]) {
                    $name = $tokens[$index + 2] ?? null;
                    $namespace = \is_array($name) && \in_array($name[0], [T_STRING, T_NAME_QUALIFIED], true) ? $name[1] : '';
                    $this->namespaces[$namespace] = true;
                } elseif (\in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true) && !$this->isAnonymousOrConstant($tokens, $index)) {
                    $name = $this->nextName($tokens, $index);
                    if (null !== $name) {
                        $full = (null === $namespace || '' === $namespace ? '' : $namespace.'\\').$name;
                        $open[] = ['name' => $full, 'start' => $this->startLine($tokens, $index, $line), 'body' => null, 'depth' => $depth];
                        $this->files[strtolower($full)] ??= $file;
                        if (null === $namespace) {
                            $this->namespaces[''] = true;
                        }
                    }
                } elseif (\in_array($id, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                    ++$depth;
                } elseif (T_FUNCTION === $id && null === $namespace && 0 === $depth) {
                    $this->namespaces[''] = true;
                }

                continue;
            }

            if ('{' === $token) {
                if ([] !== $open && null === $open[\count($open) - 1]['body']) {
                    $open[\count($open) - 1]['body'] = $this->lineAt($tokens, $index);
                }
                ++$depth;
            } elseif ('}' === $token) {
                --$depth;
                $last = [] === $open ? null : $open[\count($open) - 1];
                if (null !== $last && $last['depth'] === $depth) {
                    array_pop($open);
                    $this->classes[$file][] = ['name' => $last['name'], 'start' => $last['start'], 'body' => $last['body'] ?? $last['start'], 'end' => $this->lineAt($tokens, $index)];
                }
            }
        }
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     */
    private function isAnonymousOrConstant(array $tokens, int $index): bool
    {
        for ($previous = $index - 1; $previous >= 0; --$previous) {
            $token = $tokens[$previous];
            if (\is_array($token) && \in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_FINAL, T_ABSTRACT, T_READONLY], true)) {
                continue;
            }

            // `new class` and `Foo::class`; `new #[A] class` is told apart by its missing name.
            return \is_array($token) && \in_array($token[0], [T_NEW, T_DOUBLE_COLON, T_NULLSAFE_OBJECT_OPERATOR, T_OBJECT_OPERATOR], true);
        }

        return false;
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     */
    private function nextName(array $tokens, int $index): ?string
    {
        for ($next = $index + 1, $count = \count($tokens); $next < $count; ++$next) {
            $token = $tokens[$next];
            if (\is_array($token) && T_WHITESPACE === $token[0]) {
                continue;
            }

            return \is_array($token) && T_STRING === $token[0] ? $token[1] : null;
        }

        return null;
    }

    /**
     * The line a class-like starts on as php-parser counts it: its first attribute, else its
     * first modifier, else its keyword.
     *
     * @param list<array{int, string, int}|string> $tokens
     */
    private function startLine(array $tokens, int $index, int $line): int
    {
        for ($previous = $index - 1; $previous >= 0; --$previous) {
            $token = $tokens[$previous];
            if (\is_array($token) && \in_array($token[0], [T_FINAL, T_ABSTRACT, T_READONLY], true)) {
                $line = $token[2];
            } elseif (']' === $token) {
                // An attribute group: back to its `#[`.
                for ($depth = 0; $previous >= 0; --$previous) {
                    $inner = $tokens[$previous];
                    if (']' === $inner) {
                        ++$depth;
                    } elseif ('[' === $inner || (\is_array($inner) && T_ATTRIBUTE === $inner[0])) {
                        --$depth;
                        if (0 === $depth && \is_array($inner)) {
                            $line = $inner[2];

                            break;
                        }
                    }
                }
            } elseif (!\is_array($token) || !\in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                break;
            }
        }

        return $line;
    }

    /**
     * @param list<array{int, string, int}|string> $tokens
     */
    private function lineAt(array $tokens, int $index): int
    {
        for ($previous = $index; $previous >= 0; --$previous) {
            $token = $tokens[$previous];
            if (\is_array($token)) {
                return $token[2] + substr_count($token[1], "\n");
            }
        }

        return 1;
    }
}
