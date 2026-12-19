<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

/**
 * Mago sends a rule only the subtrees of the nodes it targets, without their ancestors: a rule
 * needing context targets the method or class and looks down from there. Walking every node in PHP
 * is slow, so the nodes of a kind are read once per file from Mago's index.
 */
final class Nodes
{
    /** @var \WeakMap<SourceFile, array<string, list<Node>>>|null */
    private static ?\WeakMap $byKind = null;

    /**
     * @return list<Node> the nodes of these kinds inside the scope, in source order
     */
    public static function within(SourceFile $file, Node $scope, NodeKind ...$kinds): array
    {
        self::$byKind ??= new \WeakMap();
        $cached = self::$byKind[$file] ?? [];
        $nodes = [];
        foreach ($kinds as $kind) {
            $cached[$kind->value] ??= $file->getNodes($kind);
            foreach ($cached[$kind->value] as $node) {
                if ($node->id !== $scope->id && $scope->span->contains($node->span)) {
                    $nodes[] = $node;
                }
            }
        }
        self::$byKind[$file] = $cached;
        usort($nodes, static fn (Node $a, Node $b): int => $a->span->start <=> $b->span->start);

        return $nodes;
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

    /** The methods and functions directly in a scope: none of a nested function, closure aside, or class. */
    public static function belongsTo(SourceFile $file, Node $node, Node $scope): bool
    {
        foreach ($file->getAncestors($node) as $ancestor) {
            if ($ancestor->id === $scope->id) {
                return true;
            }

            if (\in_array($ancestor->kind, [NodeKind::Method, NodeKind::Function, NodeKind::AnonymousClass, ...ClassLike::KINDS], true)) {
                return false;
            }
        }

        return false;
    }
}
