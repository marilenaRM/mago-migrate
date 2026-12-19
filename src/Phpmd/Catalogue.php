<?php

declare(strict_types=1);

namespace MagoMigrate\Phpmd;

/**
 * PHPMD's built-in rules and the defaults of their properties, as PHPMD ships them in
 * src/main/resources/rulesets/*.xml. Kept here so a migration does not need PHPMD installed.
 */
final class Catalogue
{
    /** @var array<string, array<string, array<string, string>>> ruleset => rule => property defaults */
    private const array RULESETS = [
        'cleancode' => [
            'BooleanArgumentFlag' => ['exceptions' => '', 'ignorepattern' => ''],
            'ElseExpression' => [],
            'IfStatementAssignment' => [],
            'StaticAccess' => ['exceptions' => '', 'ignorepattern' => ''],
            'DuplicatedArrayKey' => [],
            'ErrorControlOperator' => [],
            'MissingImport' => ['ignore-global' => 'false'],
            'UndefinedVariable' => [],
        ],
        'codesize' => [
            'CyclomaticComplexity' => ['reportLevel' => '10', 'showClassesComplexity' => 'true', 'showMethodsComplexity' => 'true'],
            'NPathComplexity' => ['minimum' => '200'],
            'ExcessiveMethodLength' => ['minimum' => '100', 'ignore-whitespace' => 'false'],
            'ExcessiveClassLength' => ['minimum' => '1000', 'ignore-whitespace' => 'false'],
            'ExcessiveParameterList' => ['minimum' => '10'],
            'ExcessivePublicCount' => ['minimum' => '45'],
            'TooManyFields' => ['maxfields' => '15'],
            'TooManyMethods' => ['maxmethods' => '25', 'ignorepattern' => '(^(set|get|is|has|with))i'],
            'TooManyPublicMethods' => ['maxmethods' => '10', 'ignorepattern' => '(^(set|get|is|has|with))i'],
            'ExcessiveClassComplexity' => ['maximum' => '50'],
        ],
        'controversial' => [
            'Superglobals' => [],
            'CamelCaseClassName' => [],
            'CamelCasePropertyName' => ['allow-underscore' => 'false', 'allow-underscore-test' => 'false'],
            'CamelCaseMethodName' => ['allow-underscore' => 'false', 'allow-underscore-test' => 'false'],
            'CamelCaseParameterName' => ['allow-underscore' => 'false'],
            'CamelCaseVariableName' => ['allow-underscore' => 'false'],
        ],
        'design' => [
            'ExitExpression' => [],
            'EvalExpression' => [],
            'GotoStatement' => [],
            'NumberOfChildren' => ['minimum' => '15'],
            'DepthOfInheritance' => ['minimum' => '6'],
            'CouplingBetweenObjects' => ['maximum' => '13'],
            'DevelopmentCodeFragment' => ['unwanted-functions' => 'var_dump,print_r,debug_zval_dump,debug_print_backtrace', 'ignore-namespaces' => 'false'],
            'EmptyCatchBlock' => [],
            'CountInLoopExpression' => [],
        ],
        'naming' => [
            'LongClassName' => ['maximum' => '40', 'subtract-prefixes' => '', 'subtract-suffixes' => ''],
            'ShortClassName' => ['minimum' => '3', 'exceptions' => ''],
            'ShortVariable' => ['minimum' => '3', 'exceptions' => ''],
            'LongVariable' => ['maximum' => '20', 'subtract-prefixes' => '', 'subtract-suffixes' => ''],
            'ShortMethodName' => ['minimum' => '3', 'exceptions' => ''],
            'ConstructorWithNameAsEnclosingClass' => [],
            'ConstantNamingConventions' => [],
            'BooleanGetMethodName' => ['checkParameterizedMethods' => 'false'],
        ],
        'unusedcode' => [
            'UnusedPrivateField' => [],
            'UnusedLocalVariable' => ['allow-unused-foreach-variables' => 'false', 'exceptions' => ''],
            'UnusedPrivateMethod' => [],
            'UnusedFormalParameter' => [],
        ],
    ];

    public static function hasRuleset(string $ruleset): bool
    {
        return isset(self::RULESETS[$ruleset]);
    }

    /**
     * @return list<string>
     */
    public static function rulesIn(string $ruleset): array
    {
        return array_keys(self::RULESETS[$ruleset] ?? throw new \InvalidArgumentException(\sprintf('Unknown PHPMD ruleset "%s".', $ruleset)));
    }

    /**
     * @return array<string, string>|null null when no built-in ruleset has the rule
     */
    public static function defaultsOf(string $rule): ?array
    {
        foreach (self::RULESETS as $rules) {
            if (isset($rules[$rule])) {
                return $rules[$rule];
            }
        }

        return null;
    }

    /**
     * @return array<string, string>|null null when the ruleset has no such rule
     */
    public static function defaults(string $ruleset, string $rule): ?array
    {
        return self::RULESETS[$ruleset][$rule] ?? null;
    }
}
