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
        // Its `prefer-elseif` setting exists only in the marilenaRM/mago fork: a released Mago refuses it.
        'elseif' => false,
    ])
    ->setFinder(PhpCsFixer\Finder::create()->in(__DIR__.'/src'));
