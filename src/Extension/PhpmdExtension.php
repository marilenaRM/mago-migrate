<?php

declare(strict_types=1);

namespace MagoMigrate\Extension;

use Mago\Sdk\Extension;
use Mago\Sdk\Linter\Rule as MagoRule;
use MagoMigrate\Extension\Analyzer\ClassRule;
use MagoMigrate\Extension\Analyzer\CouplingBetweenObjects;
use MagoMigrate\Extension\Analyzer\DepthOfInheritance;
use MagoMigrate\Extension\Analyzer\NumberOfChildren;
use MagoMigrate\Extension\Analyzer\PhpmdAnalyzer;
use MagoMigrate\Extension\Rule\BooleanGetMethodName;
use MagoMigrate\Extension\Rule\CountInLoopExpression;
use MagoMigrate\Extension\Rule\ExcessiveClassLength;
use MagoMigrate\Extension\Rule\ExcessivePublicCount;
use MagoMigrate\Extension\Rule\ExitExpression;
use MagoMigrate\Extension\Rule\LongClassName;
use MagoMigrate\Extension\Rule\LongVariable;
use MagoMigrate\Extension\Rule\NPathComplexity;
use MagoMigrate\Extension\Rule\ShortClassName;
use MagoMigrate\Extension\Rule\ShortMethodName;
use MagoMigrate\Extension\Rule\ShortVariable;
use MagoMigrate\Extension\Rule\StaticAccess;
use MagoMigrate\Extension\Rule\TooManyPublicMethods;
use MagoMigrate\Extension\Rule\UnusedLocalVariable;
use MagoMigrate\Phpmd\Rule;
use MagoMigrate\Phpmd\Ruleset;

/**
 * The PHPMD rules Mago has no check for, run as a Mago extension with the ruleset's properties.
 */
final class PhpmdExtension
{
    public const string IDENTIFIER = 'mago-migrate/phpmd';

    /**
     * The extension host's environment variable holding, as JSON, the PHPMD rules to run and their
     * properties: the migrated project no longer needs its PHPMD ruleset.
     */
    public const string RULES_VARIABLE = 'MAGO_MIGRATE_PHPMD_RULES';

    /** PHPMD rule => the code its extension rule reports. */
    public const array CODES = [
        'BooleanGetMethodName' => BooleanGetMethodName::CODE,
        'CountInLoopExpression' => CountInLoopExpression::CODE,
        'CouplingBetweenObjects' => CouplingBetweenObjects::CODE,
        'DepthOfInheritance' => DepthOfInheritance::CODE,
        'ExcessiveClassLength' => ExcessiveClassLength::CODE,
        'ExcessivePublicCount' => ExcessivePublicCount::CODE,
        'ExitExpression' => ExitExpression::CODE,
        'LongClassName' => LongClassName::CODE,
        'LongVariable' => LongVariable::CODE,
        'NPathComplexity' => NPathComplexity::CODE,
        'NumberOfChildren' => NumberOfChildren::CODE,
        'ShortClassName' => ShortClassName::CODE,
        'ShortMethodName' => ShortMethodName::CODE,
        'ShortVariable' => ShortVariable::CODE,
        'StaticAccess' => StaticAccess::CODE,
        'TooManyPublicMethods' => TooManyPublicMethods::CODE,
        'UnusedLocalVariable' => UnusedLocalVariable::CODE,
    ];

    /**
     * @return string|null the value of {@see self::RULES_VARIABLE}, or null when the ruleset uses none of the rules
     */
    public static function environment(Ruleset $ruleset): ?string
    {
        $rules = [];
        foreach (array_keys(self::CODES) as $name) {
            $rule = $ruleset->get($name);
            if (null !== $rule) {
                $rules[$name] = (object) $rule->properties;
            }
        }

        return [] === $rules ? null : json_encode($rules, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    public static function fromEnvironment(string $value): Extension
    {
        /** @var array<string, array<string, string>> $rules */
        $rules = json_decode($value, true, flags: \JSON_THROW_ON_ERROR);
        $linterRules = [];
        $classRules = [];
        foreach ($rules as $name => $properties) {
            $rule = new Rule($name, $properties);
            $classRule = self::classRule($rule);
            if (null !== $classRule) {
                $classRules[] = $classRule;
            } else {
                $linterRules[] = self::rule($rule);
            }
        }

        $analyzerPlugins = [] === $classRules ? [] : [new PhpmdAnalyzer($classRules)];

        return new Extension(self::IDENTIFIER, 'PHPMD rules for Mago', '0.1.0', linterRules: $linterRules, analyzerPlugins: $analyzerPlugins);
    }

    /** A rule that needs the class hierarchy, which only `mago analyze` holds, runs in the analyzer plugin. */
    private static function classRule(Rule $rule): ?ClassRule
    {
        return match ($rule->name) {
            'CouplingBetweenObjects' => new CouplingBetweenObjects($rule->intProperty('maximum')),
            // Like PHPMD, a `maximum` property wins over `minimum` and reports above it, not at it.
            'DepthOfInheritance' => isset($rule->properties['maximum'])
                ? new DepthOfInheritance($rule->intProperty('maximum'), strict: true)
                : new DepthOfInheritance($rule->intProperty('minimum')),
            'NumberOfChildren' => new NumberOfChildren($rule->intProperty('minimum')),
            default => null,
        };
    }

    private static function rule(Rule $rule): MagoRule
    {
        return match ($rule->name) {
            'BooleanGetMethodName' => new BooleanGetMethodName($rule->boolProperty('checkParameterizedMethods')),
            'CountInLoopExpression' => new CountInLoopExpression(),
            'ExcessiveClassLength' => new ExcessiveClassLength($rule->intProperty('minimum')),
            'ExcessivePublicCount' => new ExcessivePublicCount($rule->intProperty('minimum')),
            'ExitExpression' => new ExitExpression(),
            'LongClassName' => new LongClassName($rule->intProperty('maximum'), self::list($rule->property('subtract-prefixes')), self::list($rule->property('subtract-suffixes'))),
            'LongVariable' => new LongVariable($rule->intProperty('maximum'), self::list($rule->property('subtract-prefixes')), self::list($rule->property('subtract-suffixes'))),
            'NPathComplexity' => new NPathComplexity($rule->intProperty('minimum')),
            'ShortClassName' => new ShortClassName($rule->intProperty('minimum'), self::list($rule->property('exceptions'))),
            // PHPMD splits these exceptions without trimming them.
            'ShortMethodName' => new ShortMethodName($rule->intProperty('minimum'), explode(',', $rule->property('exceptions'))),
            'TooManyPublicMethods' => new TooManyPublicMethods($rule->intProperty('maxmethods'), $rule->property('ignorepattern')),
            'ShortVariable' => new ShortVariable($rule->intProperty('minimum'), self::list($rule->property('exceptions'))),
            // PHPMD compares class names without their leading backslash.
            'StaticAccess' => new StaticAccess(array_map(static fn (string $class): string => ltrim($class, '\\'), self::list($rule->property('exceptions'))), $rule->property('ignorepattern')),
            // PHPMD splits these exceptions without trimming them.
            'UnusedLocalVariable' => new UnusedLocalVariable($rule->boolProperty('allow-unused-foreach-variables'), explode(',', $rule->property('exceptions'))),
            default => throw new \LogicException(\sprintf('No extension rule for PHPMD rule %s.', $rule->name)),
        };
    }

    /**
     * @return list<string>
     */
    private static function list(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $item): bool => '' !== $item));
    }
}
