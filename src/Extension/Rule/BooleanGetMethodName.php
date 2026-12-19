<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Rule;

use Mago\Sdk\Linter\LintContext;
use Mago\Sdk\Linter\Rule;
use Mago\Sdk\Linter\RuleDefinition;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\NodeKind;
use MagoMigrate\Extension\ClassLike;
use Mago\Sdk\Syntax\Node;
use Mago\Sdk\Syntax\SourceFile;
use Mago\Sdk\Syntax\Trivia;
use Mago\Sdk\Syntax\TriviaKind;
use MagoMigrate\Extension\Scope;

/**
 * PHPMD's BooleanGetMethodName: a `get…()` method whose docblock says it returns a bool. Like PHPMD,
 * a native `: bool` return type alone is not read.
 */
final class BooleanGetMethodName implements Rule
{
    public const string CODE = 'phpmd-boolean-get-method-name';

    /** @var \WeakMap<SourceFile, list<Trivia>> */
    private \WeakMap $trivia;

    public function __construct(
        private readonly bool $checkParameterizedMethods = false,
    ) {
        $this->trivia = new \WeakMap();
    }

    public function getDefinition(): RuleDefinition
    {
        return new RuleDefinition(self::CODE, 'PHPMD BooleanGetMethodName', 'Reports get methods returning a boolean.', Level::Error, true, ClassLike::KINDS);
    }

    public function lint(LintContext $context): void
    {
        $file = $context->file;
        foreach (ClassLike::members($file, $context->node) as $method) {
            if (NodeKind::Method !== $method->kind) {
                continue;
            }

            $name = Scope::name($file, $method);
            if (1 !== preg_match('(^_?get)i', $name) || 1 !== preg_match('(\*\s*@return\s+bool(ean)?\s)i', $this->docComment($file, $method))) {
                continue;
            }

            if (!$this->checkParameterizedMethods || 0 === $this->parameterCount($file, $method)) {
                $context->report(Issue::new(\sprintf("The '%s()' method which returns a boolean should be named 'is...()' or 'has...()'", $name), $method->span));
            }
        }
    }

    /**
     * The doc comment before the method, as pdepend reads it: plain comments and attributes may sit
     * between them, code may not.
     */
    private function docComment(SourceFile $file, Node $method): string
    {
        $trivia = $this->trivia[$file] ??= $file->getTrivia();
        // The last trivia before the method, by binary search: a file can hold thousands.
        [$low, $high] = [0, \count($trivia)];
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($trivia[$middle]->span->end <= $method->span->start) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        $cursor = $method->span->start;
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

    private function parameterCount(SourceFile $file, Node $method): int
    {
        foreach ($file->getChildren($method) as $child) {
            if (NodeKind::FunctionLikeParameterList === $child->kind) {
                return \count($file->getChildren($child));
            }
        }

        return 0;
    }
}
