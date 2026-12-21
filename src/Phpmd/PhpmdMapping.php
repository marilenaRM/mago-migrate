<?php

declare(strict_types=1);

namespace MagoMigrate\Phpmd;

use MagoMigrate\Extension\Analyzer\PhpmdAnalyzer;
use MagoMigrate\Extension\PhpmdExtension;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * PHPMD rule → Mago check. PHPMD reports a metric once it reaches its threshold, Mago once
 * it exceeds it: thresholds are translated as `PHPMD value - 1`.
 *
 * A status of Equivalent is a claim the parity fixtures check (tests/Fixtures/phpmd).
 */
final class PhpmdMapping
{
    /** Some Mago rules are off by default; PHPMD fails on any violation. */
    private const array ENABLED = ['enabled' => true, 'level' => 'Error'];

    /** @var array<string, list<string>> the properties each translation reads; any other set away from its default is reported */
    private const array TRANSLATED = [
        'CyclomaticComplexity' => ['reportLevel'],
        'ExcessiveClassComplexity' => ['maximum'],
        'ExcessiveMethodLength' => ['minimum', 'ignore-whitespace'],
        'ExcessiveParameterList' => ['minimum'],
        'TooManyFields' => ['maxfields'],
        'TooManyMethods' => ['maxmethods', 'ignorepattern'],
        'DevelopmentCodeFragment' => ['unwanted-functions', 'ignore-namespaces'],
        'BooleanGetMethodName' => ['checkParameterizedMethods'],
        'ExcessiveClassLength' => ['minimum'],
        'ExcessivePublicCount' => ['minimum'],
        'LongClassName' => ['maximum', 'subtract-prefixes', 'subtract-suffixes'],
        'LongVariable' => ['maximum', 'subtract-prefixes', 'subtract-suffixes'],
        'NPathComplexity' => ['minimum'],
        'CouplingBetweenObjects' => ['maximum'],
        'DepthOfInheritance' => ['minimum', 'maximum'],
        'NumberOfChildren' => ['minimum'],
        'ShortClassName' => ['minimum', 'exceptions'],
        'ShortMethodName' => ['minimum', 'exceptions'],
        'ShortVariable' => ['minimum', 'exceptions'],
        'UnusedLocalVariable' => ['allow-unused-foreach-variables', 'exceptions'],
        'StaticAccess' => ['exceptions', 'ignorepattern'],
        'TooManyPublicMethods' => ['maxmethods', 'ignorepattern'],
    ];

    public function translate(Rule $rule, Ruleset $ruleset): Translation
    {
        $translation = $this->translateRule($rule, $ruleset);
        $untranslated = $this->untranslatedProperties($rule);
        if (Status::Missing === $translation->status || [] === $untranslated) {
            return $translation;
        }

        return new Translation(
            $translation->sourceRule,
            Status::Approximate,
            $translation->lintRules,
            $translation->analyzerCodes,
            $translation->analyzerSettings,
            [...$translation->notes, 'Mago has no equivalent for `'.implode('`, `', $untranslated).'`.'],
            $translation->extensionCodes,
        );
    }

    private function translateRule(Rule $rule, Ruleset $ruleset): Translation
    {
        $name = $rule->name;

        return match ($name) {
            'CyclomaticComplexity' => $this->lint($name, Status::Approximate, 'cyclomatic-complexity', [
                'method-threshold' => $rule->intProperty('reportLevel') - 1,
            ], 'PHPMD and Mago do not count every construct alike: a method mixing `&&`, `||`, `?:`, `case`, `catch` and `??` scores 10 in PHPMD, 9 in Mago.'),
            'ExcessiveClassComplexity' => $this->lint($name, Status::Approximate, 'cyclomatic-complexity', [
                'threshold' => $rule->intProperty('maximum') - 1,
            ], 'PHPMD sums its methods\' complexity (WMC); Mago computes one class-level complexity, which is lower.'),
            'ExcessiveMethodLength' => $this->lint($name, Status::Equivalent, 'excessive-method-length', [
                'threshold' => $rule->intProperty('minimum') - 1,
                'count-only-code-lines' => $rule->boolProperty('ignore-whitespace'),
            ]),
            'ExcessiveParameterList' => $this->lint($name, Status::Equivalent, 'excessive-parameter-list', [
                'threshold' => $rule->intProperty('minimum') - 1,
            ]),
            'TooManyFields' => $this->lint($name, Status::Equivalent, 'too-many-properties', [
                'threshold' => $rule->intProperty('maxfields'),
            ]),
            'TooManyMethods' => $this->tooManyMethods($rule),
            'BooleanArgumentFlag' => $this->lint($name, Status::Approximate, 'no-boolean-flag-parameter', [
                'exclude-constructors' => false,
            ], 'PHPMD reports every `bool` parameter with a default value; Mago every `bool` parameter used as a flag, in an `if` or a ternary condition, default value or not.'),
            'ElseExpression' => $this->lint($name, Status::Approximate, 'no-else-clause', [], 'Mago also reports `elseif`.'),
            'IfStatementAssignment' => $this->lint($name, Status::Approximate, 'no-assign-in-condition', [], 'Mago only reports an assignment that is the whole condition; PHPMD also one nested in it, as in `null === ($x = f())`. Mago also checks `while` conditions.'),
            'ErrorControlOperator' => $this->lint($name, Status::Equivalent, 'no-error-control-operator'),
            'MissingImport' => $this->lint($name, Status::Approximate, 'no-fully-qualified-global-class-like', [], 'PHPMD reports fully qualified names in `new`; Mago also in type declarations and `catch`.'),
            'DuplicatedArrayKey' => $this->analyzer($name, Status::Equivalent, ['duplicate-array-key']),
            'UndefinedVariable' => $this->analyzer($name, Status::Approximate, ['undefined-variable'], [], 'PDepend reads some static property accesses, such as `new Foo::$bar()` and `Foo::$bar[0]()`, as a call named by a local variable, and PHPMD reports that variable undefined; Mago reads a static property.'),
            'CamelCaseClassName' => $this->lint($name, Status::Equivalent, 'class-name'),
            'CamelCasePropertyName' => $this->lint($name, Status::Approximate, 'property-name', ['camel' => true, 'either' => false], 'PHPMD accepts a leading capital (`$InvoiceService`); Mago does not.'),
            'CamelCaseMethodName' => $this->lint($name, Status::Equivalent, 'method-name', ['camel' => true, 'either' => false, 'use-snake-case-for-tests' => false]),
            'CamelCaseVariableName' => $this->lint($name, Status::Approximate, 'variable-name', ['camel' => true, 'either' => false, 'check-parameters' => $ruleset->has('CamelCaseParameterName')], 'PHPMD rejects a leading capital (`$InvoiceService`), Mago accepts it; PHPMD also reports a badly named parameter a second time where it is used.'),
            'CamelCaseParameterName' => $ruleset->has('CamelCaseVariableName')
                ? $this->lint($name, Status::Approximate, 'variable-name', ['check-parameters' => true], 'Shares `variable-name` with CamelCaseVariableName.')
                : $this->lint($name, Status::Approximate, 'variable-name', ['camel' => true, 'either' => false, 'check-parameters' => true], 'Mago cannot check parameters without checking local variables too.'),
            'EvalExpression' => $this->lint($name, Status::Equivalent, 'no-eval'),
            'GotoStatement' => $this->lint($name, Status::Approximate, 'no-goto', [], 'Mago also reports the label a `goto` jumps to.'),
            'DevelopmentCodeFragment' => $this->lint($name, $rule->boolProperty('ignore-namespaces') ? Status::Equivalent : Status::Approximate, 'disallowed-functions', [
                'functions' => array_values(array_filter(array_map(trim(...), explode(',', $rule->property('unwanted-functions'))))),
            ], ...$rule->boolProperty('ignore-namespaces') ? [] : ['With `ignore-namespaces=false`, PHPMD misses an unqualified `var_dump()` inside a namespace; Mago resolves it and reports it.']),
            'EmptyCatchBlock' => $this->lint($name, Status::Approximate, 'no-empty-catch-clause', [], 'Mago also reports a `catch` block that only holds a comment.'),
            'ConstructorWithNameAsEnclosingClass' => $this->lint($name, Status::Equivalent, 'no-legacy-constructor'),
            'ConstantNamingConventions' => $this->lint($name, Status::Equivalent, 'constant-name'),
            'UnusedPrivateField' => $this->analyzer($name, Status::Equivalent, ['unused-property'], ['find-unused-definitions' => true]),
            'UnusedPrivateMethod' => $this->analyzer($name, Status::Approximate, ['unused-method'], ['find-unused-definitions' => true], 'Mago sees a private method called from a used trait or through a callable; PHPMD reports it unused.'),
            'UnusedFormalParameter' => $this->analyzer($name, Status::Approximate, ['unused-parameter'], ['find-unused-parameters' => true], 'Mago leaves out a parameter the method keeps because it overrides or implements a parent signature, once it can read the parent (keep `vendor` in `[source] includes`); PHPMD reports it.'),
            'Superglobals' => new Translation($name, Status::Approximate, [
                'no-global' => self::ENABLED,
                'no-request-variable' => self::ENABLED,
            ], notes: ['Mago only reports `$GLOBALS` and `$_REQUEST`, not `$_GET`, `$_POST`, `$_SERVER` and the other superglobals; it also reports the `global` keyword.']),
            'CouplingBetweenObjects' => $this->analyzerExtension($name, 'Like PDepend, it only follows the hierarchy of the project\'s own classes: a class implementing a vendor or built-in interface is still coupled to it.'),
            'DepthOfInheritance' => $this->analyzerExtension($name, 'Like PDepend, the first vendor or built-in parent counts twice and ends the chain.'),
            'NumberOfChildren' => $this->analyzerExtension($name, 'Like PDepend, only the project\'s own classes count as children.'),
            default => isset(PhpmdExtension::CODES[$name])
                ? $this->extension($name, Status::Equivalent, PhpmdExtension::CODES[$name])
                : Translation::missing($name, 'Not a PHPMD built-in rule.'),
        };
    }

    private function tooManyMethods(Rule $rule): Translation
    {
        $pattern = $rule->property('ignorepattern');

        return $this->lint($rule->name, Status::Approximate, 'too-many-methods', [
            'threshold' => $rule->intProperty('maxmethods'),
            'count-setters-and-getters' => '' === $pattern,
        ], '' === $pattern
            ? 'Mago never counts property hooks; PHPMD has none to count.'
            : \sprintf('PHPMD leaves out the methods whose name matches `%s`; Mago only what it recognises as a getter or setter (a `getValue()` returning a constant still counts).', $pattern));
    }

    /**
     * @param array<string, bool|int|float|string|list<string>> $options
     */
    private function lint(string $sourceRule, Status $status, string $magoRule, array $options = [], string ...$notes): Translation
    {
        return new Translation($sourceRule, $status, [$magoRule => [...self::ENABLED, ...$options]], notes: array_values($notes));
    }

    private function analyzerExtension(string $sourceRule, string ...$notes): Translation
    {
        return new Translation($sourceRule, Status::Equivalent, notes: ['Runs as a PHP analyzer plugin of the mago-migrate PHPMD extension, in `mago analyze`: it needs the class hierarchy.', ...array_values($notes)], analyzerCodes: [PhpmdAnalyzer::issueCode(PhpmdExtension::CODES[$sourceRule])]);
    }

    private function extension(string $sourceRule, Status $status, string $code, string ...$notes): Translation
    {
        return new Translation($sourceRule, $status, notes: ['Runs as a PHP rule of the mago-migrate PHPMD extension.', ...array_values($notes)], extensionCodes: [$code]);
    }

    /**
     * @param list<string>        $codes
     * @param array<string, bool> $settings
     */
    private function analyzer(string $sourceRule, Status $status, array $codes, array $settings = [], string ...$notes): Translation
    {
        return new Translation($sourceRule, $status, analyzerCodes: $codes, analyzerSettings: $settings, notes: array_values($notes));
    }

    /**
     * @return list<string> `name=value` of the properties set away from PHPMD's default that the translation does not read
     */
    private function untranslatedProperties(Rule $rule): array
    {
        $untranslated = [];
        foreach (Catalogue::defaultsOf($rule->name) ?? [] as $property => $default) {
            $value = $rule->properties[$property] ?? $default;
            if ($default !== $value && !\in_array($property, self::TRANSLATED[$rule->name] ?? [], true)) {
                $untranslated[] = $property.'='.$value;
            }
        }

        return $untranslated;
    }
}
