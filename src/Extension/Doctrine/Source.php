<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

/**
 * What a file's text alone tells, where Mago sends no syntax tree.
 */
final class Source
{
    /** The named class declared last before a position of the file. */
    public static function classAt(string $contents, int $offset): ?string
    {
        $namespace = '';
        $class = null;
        $tokens = array_values(array_filter(\PhpToken::tokenize($contents), static fn (\PhpToken $token): bool => !$token->isIgnorable()));
        foreach ($tokens as $index => $token) {
            if ($token->pos >= $offset) {
                break;
            }
            $next = $tokens[$index + 1] ?? null;
            if ($token->is(\T_NAMESPACE) && null !== $next) {
                $namespace = $next->is([\T_STRING, \T_NAME_QUALIFIED]) ? $next->text.'\\' : '';
            } elseif ($token->is(\T_CLASS) && true === $next?->is(\T_STRING) && true !== ($tokens[$index - 1] ?? null)?->is(\T_DOUBLE_COLON)) {
                $class = $namespace.$next->text;
            }
        }

        return $class;
    }

    /** Where the declaration around a position starts, its attributes included. */
    public static function statementStart(string $contents, int $offset): int
    {
        $start = null;
        foreach (\PhpToken::tokenize($contents) as $token) {
            if ($token->pos >= $offset) {
                break;
            }
            if (\in_array($token->text, [';', '{', '}'], true)) {
                $start = null;
            } elseif (!$token->isIgnorable()) {
                $start ??= $token->pos;
            }
        }

        return $start ?? $offset;
    }
}
