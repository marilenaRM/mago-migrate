<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

/**
 * PHPMD checks the code of methods and functions; closures belong to the method around them.
 */
final class Scope
{
    public static function of(SourceFile $file, Node $node): ?Node
    {
        foreach ($file->getAncestors($node) as $ancestor) {
            if (NodeKind::Method === $ancestor->kind || NodeKind::Function === $ancestor->kind) {
                return $ancestor;
            }
        }

        return null;
    }

    public static function name(SourceFile $file, Node $scope): string
    {
        foreach ($file->getChildren($scope) as $child) {
            if (NodeKind::LocalIdentifier === $child->kind) {
                return $file->getText($child);
            }
        }

        return '';
    }

    public static function kind(Node $scope): string
    {
        return NodeKind::Method === $scope->kind ? 'method' : 'function';
    }
}
