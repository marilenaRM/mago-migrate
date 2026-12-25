<?php

declare(strict_types=1);

require_once __DIR__.'/insights/NoInsight.php';

use App\Insights\NoInsight;
use NunoMaduro\PhpInsights\Domain\Insights\ForbiddenFinalClasses;
use NunoMaduro\PhpInsights\Domain\Insights\ForbiddenTraits;
use NunoMaduro\PhpInsights\Domain\Insights\MethodCyclomaticComplexityIsHigh;
use NunoMaduro\PhpInsights\Domain\Metrics\Architecture\Classes;
use NunoMaduro\PhpInsights\Domain\Metrics\Code\Code;
use NunoMaduro\PhpInsights\Domain\Sniffs\ForbiddenSetterSniff;
use PHP_CodeSniffer\Standards\Generic\Sniffs\Files\LineLengthSniff;
use PHP_CodeSniffer\Standards\Generic\Sniffs\PHP\ForbiddenFunctionsSniff;
use PHP_CodeSniffer\Standards\Squiz\Sniffs\PHP\EvalSniff;

return [
    'preset' => 'default',
    'exclude' => ['Generated'],
    'add' => [
        Classes::class => [ForbiddenFinalClasses::class],
        Code::class => [NoInsight::class],
    ],
    'remove' => [LineLengthSniff::class],
    'config' => [
        EvalSniff::class => ['exclude' => ['src/Legacy']],
        ForbiddenFunctionsSniff::class => ['forbiddenFunctions' => ['dump' => null]],
        ForbiddenSetterSniff::class => ['allowedMethodRegex' => ['/^setLocale$/']],
        ForbiddenTraits::class => ['exclude' => ['src/Legacy']],
        MethodCyclomaticComplexityIsHigh::class => ['maxMethodComplexity' => 3],
    ],
    'requirements' => ['min-quality' => 90],
];
