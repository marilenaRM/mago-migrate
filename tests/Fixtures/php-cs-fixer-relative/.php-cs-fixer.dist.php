<?php

// A helper function and a finder relative to where PHP-CS-Fixer runs, as many projects write it.
function finder(): PhpCsFixer\Finder
{
    return PhpCsFixer\Finder::create()->in('src');
}

return (new PhpCsFixer\Config())->setRules(['@PSR12' => true])->setFinder(finder());
