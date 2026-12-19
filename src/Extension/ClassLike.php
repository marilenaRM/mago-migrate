<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

/**
 * What the PHPMD rules read of a class, interface, trait or enum and of its members.
 */
final class ClassLike
{
    public const array KINDS = [NodeKind::Class_, NodeKind::Interface, NodeKind::Trait, NodeKind::Enum];

    public static function name(SourceFile $file, Node $node): string
    {
        foreach ($file->getChildren($node) as $child) {
            if (NodeKind::LocalIdentifier === $child->kind) {
                return $file->getText($child);
            }
        }

        return '';
    }

    public static function label(Node $node): string
    {
        return match ($node->kind) {
            NodeKind::Interface => 'interface',
            NodeKind::Trait => 'trait',
            NodeKind::Enum => 'enum',
            default => 'class',
        };
    }

    /**
     * @return list<Node> the methods, properties and constants declared in the body
     */
    public static function members(SourceFile $file, Node $node): array
    {
        $members = [];
        foreach ($file->getChildren($node) as $child) {
            if (NodeKind::ClassLikeMember === $child->kind && null !== $member = $file->getChildren($child)[0] ?? null) {
                $members[] = $member;
            }
        }

        return $members;
    }

    /** A method or property with no visibility modifier, `var` included, is public. */
    public static function isPublic(SourceFile $file, Node $member): bool
    {
        $holder = NodeKind::Property === $member->kind ? ($file->getChildren($member)[0] ?? $member) : $member;
        foreach ($file->getChildren($holder) as $child) {
            if (NodeKind::Modifier === $child->kind && \in_array(strtolower($file->getText($child)), ['protected', 'private'], true)) {
                return false;
            }
        }

        return true;
    }

    /** `public $a, $b;` declares two properties. */
    public static function propertyCount(SourceFile $file, Node $property): int
    {
        $holder = $file->getChildren($property)[0] ?? $property;

        return \count(array_filter($file->getChildren($holder), static fn (Node $child): bool => NodeKind::PropertyItem === $child->kind));
    }

    /** PHPMD starts a class at its modifiers or keyword, after its attributes. */
    public static function startLine(SourceFile $file, Node $node): int
    {
        foreach ($file->getChildren($node) as $child) {
            if (NodeKind::AttributeList !== $child->kind) {
                return self::line($file, $child->span->start);
            }
        }

        return self::line($file, $node->span->start);
    }

    public static function line(SourceFile $file, int $offset): int
    {
        return substr_count($file->contents, "\n", 0, $offset) + 1;
    }

    /**
     * PHPMD's own name length: one matching suffix and one matching prefix taken off.
     *
     * @param list<string> $prefixes
     * @param list<string> $suffixes
     */
    public static function lengthWithout(string $name, array $prefixes, array $suffixes): int
    {
        $length = \strlen($name);
        foreach ($suffixes as $suffix) {
            if (str_ends_with($name, $suffix)) {
                $length -= \strlen($suffix);

                break;
            }
        }

        foreach ($prefixes as $prefix) {
            if (str_starts_with($name, $prefix)) {
                $length -= \strlen($prefix);

                break;
            }
        }

        return $length;
    }

    /** A warning would reach Mago through the worker's stdout, so a bad pattern fails up front. */
    public static function assertPattern(string $rule, string $pattern): void
    {
        if ('' !== $pattern && false === @preg_match($pattern, '')) {
            throw new \InvalidArgumentException(\sprintf('%s ignorepattern "%s" is not a valid regular expression.', $rule, $pattern));
        }
    }
}
