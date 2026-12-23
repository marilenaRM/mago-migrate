<?php

declare(strict_types=1);

namespace Custom\Sniffs\Naming;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

final class NoFooSniff implements Sniff
{
    public function register(): array
    {
        return [T_STRING];
    }

    public function process(File $phpcsFile, $stackPtr): void
    {
        if ('crash' === $phpcsFile->getTokens()[$stackPtr]['content']) {
            throw new \RuntimeException('Crashed.');
        }
        if ('foo' === $phpcsFile->getTokens()[$stackPtr]['content']) {
            $phpcsFile->addError('No foo.', $stackPtr, 'Found');
        }
    }
}
