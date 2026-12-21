<?php

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS' => true,
        'single_quote' => true,
        'no_unused_imports' => true,
        'concat_space' => ['spacing' => 'none'],
        // Mago has no fix for it.
        'strict_comparison' => true,
    ])
    ->setFinder(PhpCsFixer\Finder::create()->in(__DIR__.'/src'));
