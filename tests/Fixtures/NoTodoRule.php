<?php

declare(strict_types=1);

namespace MagoMigrate\Tests\Fixtures;

use TwigCsFixer\Rules\AbstractRule;
use TwigCsFixer\Token\Tokens;

/**
 * A project's own Twig-CS-Fixer rule.
 */
final class NoTodoRule extends AbstractRule
{
    protected function process(int $tokenIndex, Tokens $tokens): void
    {
    }
}
