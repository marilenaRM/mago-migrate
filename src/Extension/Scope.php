<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\NodeKind;
use Mago\Sdk\Syntax\SourceFile;

/**
 * The method or function a PHPMD message names.
 */
final class Scope
{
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
