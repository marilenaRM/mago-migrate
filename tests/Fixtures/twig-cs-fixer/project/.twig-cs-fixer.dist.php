<?php

declare(strict_types=1);

use TwigCsFixer\Rules;

$ruleset = new TwigCsFixer\Ruleset\Ruleset();
$ruleset->addStandard(new TwigCsFixer\Standard\TwigCsFixer());
$ruleset->addStandard(new TwigCsFixer\Standard\Symfony());
$ruleset->addRule(new Rules\Node\ForbiddenFilterRule(['raw']));
$ruleset->addRule(new Rules\Node\ForbiddenFilterRule(['spaceless']));
$ruleset->addRule(new MagoMigrate\Tests\Fixtures\NoTodoRule());

// Relative to the directory Twig-CS-Fixer runs from.
$finder = (new TwigCsFixer\File\Finder())->in(['templates', 'emails'])->exclude('legacy')->notName('old.html.twig');

return (new TwigCsFixer\Config\Config())
    ->setRuleset($ruleset)
    ->setFinder($finder)
    ->allowNonFixableRules('1' !== getenv('ONLY_FIXABLE'));
