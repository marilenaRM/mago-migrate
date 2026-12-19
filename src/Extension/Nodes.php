<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;
use Mago\Sdk\Syntax\Trivia;
use Mago\Sdk\Syntax\TriviaKind;

/**
 * Mago sends a rule only the subtrees of the nodes it targets, without their ancestors: a rule
 * needing context targets the method or class and looks down from there. Walking every node in PHP
 * is slow, so the nodes of a kind are read once per file from Mago's index.
 */
final class Nodes
{
    /** @var \WeakMap<SourceFile, array<string, list<Node>>>|null */
    private static ?\WeakMap $byKind = null;

    /** @var \WeakMap<SourceFile, list<Trivia>>|null */
    private static ?\WeakMap $trivia = null;

    /** @var \WeakMap<SourceFile, array<int, string>>|null namespace declarations, by offset */
    private static ?\WeakMap $namespaces = null;

    /** @var \WeakMap<SourceFile, array<int, true>>|null the methods of anonymous classes, by id */
    private static ?\WeakMap $anonymousMethods = null;

    /**
     * @return list<Node> the nodes of these kinds inside the scope, in source order
     */
    public static function within(SourceFile $file, Node $scope, NodeKind ...$kinds): array
    {
        $nodes = [];
        foreach ($kinds as $kind) {
            foreach (self::of($file, $kind) as $node) {
                if ($node->id !== $scope->id && $scope->span->contains($node->span)) {
                    $nodes[] = $node;
                }
            }
        }
        usort($nodes, static fn (Node $a, Node $b): int => $a->span->start <=> $b->span->start);

        return $nodes;
    }

    /**
     * @return list<Node> the file's nodes of a kind, with their ancestors
     */
    public static function of(SourceFile $file, NodeKind $kind): array
    {
        self::$byKind ??= new \WeakMap();
        $cached = self::$byKind[$file] ?? [];
        $cached[$kind->value] ??= $file->getNodes($kind);
        self::$byKind[$file] = $cached;

        return $cached[$kind->value];
    }

    /**
     * Which part of a for loop holds a direct child: 0 initialisation, 1 condition, 2 update, 3 body.
     * The parts are told apart by the `;` between the child nodes, never inside one, so a `;` in a
     * string does not count.
     */
    public static function forSection(SourceFile $file, Node $for, Node $child): int
    {
        $section = 0;
        $end = null;
        foreach ($file->getChildren($for) as $part) {
            if (NodeKind::Keyword === $part->kind) {
                $end = $part->span->end;

                continue;
            }

            if (NodeKind::Expression !== $part->kind) {
                return 3;
            }

            if (null !== $end) {
                $section += substr_count($file->getText(new Span($end, $part->span->start)), ';');
            }
            if ($part->id === $child->id) {
                return min($section, 2);
            }
            $end = $part->span->end;
        }

        return 3;
    }

    /**
     * Whether a node belongs to a method or function as PHPMD sees it: closures and anonymous classes
     * are part of it, methods included; a nested function or named class is not.
     */
    public static function belongsTo(SourceFile $file, Node $node, Node $scope): bool
    {
        $method = false;
        foreach ($file->getAncestors($node) as $ancestor) {
            if ($ancestor->id === $scope->id) {
                return !$method;
            }

            if (NodeKind::Function === $ancestor->kind || \in_array($ancestor->kind, ClassLike::KINDS, true)) {
                return false;
            }

            // A method counts as its anonymous class's, and so as the method around them.
            $method = NodeKind::Method === $ancestor->kind || ($method && NodeKind::AnonymousClass !== $ancestor->kind);
        }

        return false;
    }

    /** PHPMD checks no method of an anonymous class on its own: they belong to the method around it. */
    public static function inAnonymousClass(SourceFile $file, Node $method): bool
    {
        self::$anonymousMethods ??= new \WeakMap();
        if (!isset(self::$anonymousMethods[$file])) {
            // Mago sends the targeted method without its ancestors; the file's index has them.
            $ids = [];
            foreach (self::of($file, NodeKind::Method) as $indexed) {
                foreach ($file->getAncestors($indexed) as $ancestor) {
                    if (NodeKind::AnonymousClass === $ancestor->kind) {
                        $ids[$indexed->id] = true;
                    }
                    if (NodeKind::AnonymousClass === $ancestor->kind || \in_array($ancestor->kind, ClassLike::KINDS, true)) {
                        break;
                    }
                }
            }
            self::$anonymousMethods[$file] = $ids;
        }

        return isset(self::$anonymousMethods[$file][$method->id]);
    }

    /**
     * The namespace a position of the file is in. Mago sends no namespace node to a rule, so the
     * declarations are read from PHP's tokens, which leave strings and heredocs out.
     */
    public static function namespaceAt(SourceFile $file, int $offset): string
    {
        self::$namespaces ??= new \WeakMap();
        if (!isset(self::$namespaces[$file])) {
            $declarations = [];
            $position = 0;
            $tokens = token_get_all($file->contents);
            foreach ($tokens as $index => $token) {
                if (\is_array($token) && T_NAMESPACE === $token[0]) {
                    $next = $tokens[$index + 1] ?? null;
                    $name = $tokens[$index + 2] ?? null;
                    // `namespace\Foo` is a name relative to the namespace, not a declaration.
                    if (\is_array($next) && T_WHITESPACE === $next[0]) {
                        $declarations[$position] = \is_array($name) && \in_array($name[0], [T_STRING, T_NAME_QUALIFIED], true) ? $name[1] : '';
                    } elseif ('{' === $next) {
                        $declarations[$position] = '';
                    }
                }
                $position += \strlen(\is_array($token) ? $token[1] : $token);
            }
            self::$namespaces[$file] = $declarations;
        }

        $namespace = '';
        foreach (self::$namespaces[$file] as $start => $name) {
            if ($start > $offset) {
                break;
            }
            $namespace = $name;
        }

        return $namespace;
    }

    /**
     * The doc comment before the node, as pdepend reads it: plain comments and attributes may sit
     * between them, code may not.
     */
    public static function docComment(SourceFile $file, Node $node): string
    {
        self::$trivia ??= new \WeakMap();
        $trivia = self::$trivia[$file] ??= $file->getTrivia();
        // The last trivia before the node, by binary search: a file can hold thousands.
        [$low, $high] = [0, \count($trivia)];
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($trivia[$middle]->span->end <= $node->span->start) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        $cursor = $node->span->start;
        for ($index = $low - 1; $index >= 0; --$index) {
            $comment = $trivia[$index];
            if ('' !== trim(substr($file->contents, $comment->span->end, $cursor - $comment->span->end))) {
                return '';
            }

            if (TriviaKind::DocBlockComment === $comment->kind) {
                return $file->getText($comment->span);
            }

            $cursor = $comment->span->start;
        }

        return '';
    }
}
