<?php

declare(strict_types=1);

namespace MagoMigrate\Psalm;

use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * Psalm issue → Mago issue code. docs/psalm.md tells how the table was measured: the example of each
 * issue in Psalm's documentation ran through Mago. That shows Mago covers the case, not that both
 * agree on real code, so a translation is Approximate at best until a parity run says more.
 *
 * Psalm's own issues (its configuration, baseline and debugging annotations) are left out.
 */
final class IssueMapping
{
    private const int ALWAYS = 0;

    /** The analyzer codes of PHP's compile errors: never ignored, PHP does not run that code whatever Psalm's handlers say. */
    public const array COMPILE_ERRORS = ['parse', 'semantics'];

    /** Not in the table: they say something of Psalm, not of the code, or are the parent of other issues. */
    private const array PSALM_ONLY = ['CheckType', 'ConfigIssue', 'PluginIssue', 'TaintedInput', 'Trace', 'UndefinedTrace', 'UnrecognizedExpression', 'UnrecognizedStatement', 'UnusedBaselineEntry', 'UnusedIssueHandlerSuppression', 'UnusedPsalmSuppress'];

    /** The parents that do not follow the naming rules of parent(), null for an issue without one. */
    private const array PARENTS = [
        'ImplementedParamTypeMismatch' => 'MoreSpecificImplementedParamType',
        'InvalidDocblockParamName' => 'InvalidDocblock',
        'InvalidLiteralArgument' => 'InvalidArgument',
        'PossibleRawObjectIteration' => 'RawObjectIteration',
        'PossiblyFalseReference' => null,
        'PossiblyNullReference' => 'NullReference',
        'PossiblyUndefinedArrayOffset' => null,
        'PossiblyUndefinedIntArrayOffset' => 'PossiblyUndefinedArrayOffset',
        'PossiblyUndefinedStringArrayOffset' => 'PossiblyUndefinedArrayOffset',
        'PossiblyUndefinedStringOffset' => null,
        'RedundantCastGivenDocblockType' => 'RedundantCast',
        'RedundantConditionGivenDocblockType' => 'RedundantCondition',
        'RedundantFunctionCallGivenDocblockType' => 'RedundantFunctionCall',
        'StringIncrement' => 'InvalidOperand',
        'TraitMethodSignatureMismatch' => 'MethodSignatureMismatch',
        'UndefinedDocblockClass' => 'UndefinedClass',
        'UndefinedInterfaceMethod' => 'UndefinedMethod',
        'UndefinedMagicMethod' => 'UndefinedMethod',
        'UndefinedMagicPropertyAssignment' => 'UndefinedPropertyAssignment',
        'UndefinedMagicPropertyFetch' => 'UndefinedPropertyFetch',
        'UninitializedProperty' => 'PropertyNotSetInConstructor',
        'UnusedClosureParam' => 'UnusedParam',
        'UnusedConstructor' => 'UnusedMethod',
        'UnusedForeachValue' => 'UnusedVariable',
    ];

    /**
     * The issues by the loosest errorLevel they are still errors at, as their ERROR_LEVEL in Psalm 7.48 tells;
     * under ALWAYS, errors at every level, though some need an option to be looked for.
     */
    private const array LEVELS = [
        self::ALWAYS => [
            'AbstractMethodCall', 'CliOnlyCall', 'CliOnlyInstancesUnguarded', 'ComplexFunction', 'ComplexMethod',
            'ConstantDeclarationInTrait', 'DuplicateArrayKey', 'DuplicateClass', 'DuplicateConstant', 'DuplicateEnumCase',
            'DuplicateEnumCaseValue', 'DuplicateFunction', 'DuplicateMethod', 'DuplicateParam', 'DuplicateProperty',
            'EmptyArrayAccess', 'ExtensionRequirementViolation', 'ImplementationRequirementViolation',
            'ImpureByReferenceAssignment', 'ImpureFunctionCall', 'ImpureGlobalVariable', 'ImpureMethodCall',
            'ImpurePropertyAssignment', 'ImpurePropertyFetch', 'ImpureStaticProperty', 'ImpureStaticVariable', 'ImpureVariable',
            'InaccessibleClassConstant', 'InaccessibleMethod', 'InaccessibleProperty', 'InterfaceInstantiation',
            'InvalidAttribute', 'InvalidEnumBackingType', 'InvalidEnumCaseValue', 'InvalidEnumMethod', 'InvalidExtendClass',
            'InvalidGlobal', 'InvalidInterfaceImplementation', 'InvalidParamDefault', 'InvalidParent', 'InvalidPassByReference',
            'InvalidScope', 'InvalidStaticInvocation', 'InvalidThrow', 'LiteralKeyUnshapedArray', 'LoopInvalidation',
            'MethodSignatureMustOmitReturnType', 'MethodSignatureMustProvideReturnType', 'MissingAbstractPureAnnotation',
            'MissingDependency', 'MissingFile', 'MissingImmutableAnnotation', 'MissingInterfaceImmutableAnnotation',
            'MissingIterableValueType', 'MissingOverrideAttribute', 'MissingPureAnnotation', 'MissingTemplateParam',
            'MissingThrowsDocblock', 'NoEnumProperties', 'NoValue', 'NonInvariantPropertyType', 'NonStaticSelfCall',
            'NullArrayAccess', 'NullFunctionCall', 'NullIterator', 'NullPropertyAssignment', 'NullPropertyFetch',
            'NullReference', 'OverriddenPropertyAccess', 'ParadoxicalCondition', 'ParentNotFound', 'ParseError',
            'PossiblyUndefinedIntArrayOffset', 'PossiblyUndefinedStringArrayOffset', 'PossiblyUndefinedStringOffset',
            'PossiblyUnusedMethod', 'PossiblyUnusedParam', 'PossiblyUnusedProperty', 'PossiblyUnusedReturnValue',
            'TaintedCallable', 'TaintedCookie', 'TaintedCustom', 'TaintedEval', 'TaintedExtract', 'TaintedFile',
            'TaintedHardcodedSecret', 'TaintedHeader', 'TaintedHtml', 'TaintedHtmlAttribute', 'TaintedInclude', 'TaintedLdap',
            'TaintedLlmPrompt', 'TaintedNosql', 'TaintedPii', 'TaintedRedirect', 'TaintedSSRF', 'TaintedShell', 'TaintedSleep',
            'TaintedSql', 'TaintedStackTrace', 'TaintedSystemSecret', 'TaintedTextWithQuotes', 'TaintedTimingComparison',
            'TaintedUnserialize', 'TaintedUrlComponent', 'TaintedUrlPath', 'TaintedUrlScheme', 'TaintedUserSecret',
            'TaintedXpath', 'TooFewArguments', 'UnanalyzedCode', 'UncaughtThrowInGlobalScope', 'UndefinedAttributeClass',
            'UndefinedClass', 'UndefinedConstant', 'UndefinedDocblockClass', 'UndefinedFunction', 'UndefinedGlobalVariable',
            'UndefinedInterface', 'UndefinedTrait', 'UndefinedVariable', 'UnevaluatedCode', 'UnimplementedAbstractMethod',
            'UnimplementedInterfaceMethod', 'UnnecessaryVarAnnotation', 'UnresolvableConstant',
            'UnsupportedPropertyReferenceUsage', 'UnusedClass', 'UnusedClosureParam', 'UnusedConstructor', 'UnusedDocblockParam',
            'UnusedForeachValue', 'UnusedFunctionCall', 'UnusedMethod', 'UnusedMethodCall', 'UnusedParam', 'UnusedProperty',
            'UnusedReturnValue', 'UnusedVariable',
        ],
        1 => [
            'DynamicPropertyAssignment', 'ImmutableDependency', 'IncompatibleTypeParameters', 'IntMaskComparison',
            'InvalidClassConstantType', 'LessSpecificClassConstantType', 'LessSpecificReturnType', 'LooseEqualityComparison',
            'MissingStrictParameter', 'MixedArgument', 'MixedArgumentTypeCoercion', 'MixedArrayAccess', 'MixedArrayAssignment',
            'MixedArrayOffset', 'MixedArrayTypeCoercion', 'MixedAssignment', 'MixedClone', 'MixedFunctionCall',
            'MixedMethodCall', 'MixedOperand', 'MixedPropertyAssignment', 'MixedPropertyFetch', 'MixedPropertyTypeCoercion',
            'MixedReturnStatement', 'MixedReturnTypeCoercion', 'MixedStringOffsetAssignment', 'MutableDependency',
            'PossiblyNullOperand', 'RedundantFlag', 'RedundantIdentityWithTrue', 'RedundantNullsafeOperator',
        ],
        2 => [
            'ClassMustBeFinal', 'DeprecatedClass', 'DeprecatedConstant', 'DeprecatedFunction', 'DeprecatedInterface',
            'DeprecatedMethod', 'DeprecatedProperty', 'DeprecatedSyntax', 'DeprecatedTrait', 'DirectConstructorCall',
            'DocblockTypeContradiction', 'InvalidDocblockParamName', 'InvalidFalsableReturnType', 'InvalidStringClass',
            'LegacySyntax', 'MismatchingDocblockPropertyType', 'MissingClassConstType', 'MissingClosureParamType',
            'MissingClosureReturnType', 'MissingConstructor', 'MissingExtensionRequirement', 'MissingParamType',
            'MissingPropertyType', 'MissingReturnType', 'MissingTypeArguments', 'NullOperand', 'PrivateFinalMethod',
            'PropertyNotSetInConstructor', 'RawObjectIteration', 'RedundantCastGivenDocblockType',
            'RedundantConditionGivenDocblockType', 'RedundantFunctionCallGivenDocblockType', 'ReferenceConstraintViolation',
            'RiskyTruthyFalsyComparison', 'UnresolvableInclude', 'UnsafeGenericInstantiation', 'UnsafeInstantiation',
            'UnsupportedReferenceUsage', 'WeakHash', 'WeakRandom',
        ],
        3 => [
            'ArgumentTypeCoercion', 'CallableByReferenceMismatch', 'ImplicitFloatToIntCast', 'InsecureCookie',
            'LessSpecificReturnStatement', 'MoreSpecificReturnType', 'NonInvariantDocblockPropertyType', 'PossiblyFalseArgument',
            'PossiblyFalseIterator', 'PossiblyFalseOperand', 'PossiblyFalsePropertyAssignmentValue', 'PossiblyFalseReference',
            'PossiblyInvalidArgument', 'PossiblyInvalidArrayAccess', 'PossiblyInvalidArrayAssignment',
            'PossiblyInvalidArrayOffset', 'PossiblyInvalidCast', 'PossiblyInvalidClone', 'PossiblyInvalidFunctionCall',
            'PossiblyInvalidIterator', 'PossiblyInvalidMethodCall', 'PossiblyInvalidOperand',
            'PossiblyInvalidPropertyAssignment', 'PossiblyInvalidPropertyAssignmentValue', 'PossiblyInvalidPropertyFetch',
            'PossiblyNullArgument', 'PossiblyNullArrayAccess', 'PossiblyNullArrayAssignment', 'PossiblyNullArrayOffset',
            'PossiblyNullFunctionCall', 'PossiblyNullIterator', 'PossiblyNullPropertyAssignment',
            'PossiblyNullPropertyAssignmentValue', 'PossiblyNullPropertyFetch', 'PossiblyNullReference',
            'PossiblyUndefinedArrayOffset', 'PossiblyUndefinedGlobalVariable', 'PossiblyUndefinedMethod',
            'PossiblyUndefinedVariable', 'PropertyTypeCoercion', 'RiskyCast',
        ],
        4 => [
            'ContinueTargetingSwitch', 'FalseOperand', 'ForbiddenCode', 'HiddenGeneratorReturn', 'IfThisIsMismatch',
            'ImplementedParamTypeMismatch', 'ImplementedReturnTypeMismatch', 'ImplicitToStringCast', 'InheritorViolation',
            'InternalClass', 'InternalFunction', 'InternalMethod', 'InternalProperty', 'InvalidDocblock',
            'InvalidLiteralArgument', 'InvalidOperand', 'InvalidScalarArgument', 'InvalidToString',
            'MismatchingDocblockParamType', 'MismatchingDocblockReturnType', 'MissingDocblockType', 'NoInterfaceProperties',
            'PossibleRawObjectIteration', 'PossiblyInvalidDocblockTag', 'RedundantCast', 'RedundantCondition',
            'RedundantFunctionCall', 'RedundantPropertyInitializationCheck', 'ReferenceReusedFromConfusingScope',
            'StringIncrement', 'TooManyArguments', 'TypeDoesNotContainNull', 'TypeDoesNotContainType', 'UndefinedMagicMethod',
            'UndefinedMagicPropertyAssignment', 'UndefinedMagicPropertyFetch',
        ],
        5 => [
            'ConstructorSignatureMismatch', 'FalsableReturnStatement', 'InvalidNullableReturnType',
            'LessSpecificImplementedReturnType', 'MoreSpecificImplementedParamType', 'NullableReturnStatement',
            'UndefinedInterfaceMethod', 'UndefinedThisPropertyAssignment', 'WeakCipher', 'XmlExternalEntity',
        ],
        6 => [
            'AmbiguousConstantInheritance', 'InvalidArgument', 'InvalidArrayAccess', 'InvalidArrayAssignment',
            'InvalidArrayOffset', 'InvalidCast', 'InvalidCatch', 'InvalidClass', 'InvalidClone',
            'InvalidConstantAssignmentValue', 'InvalidFunctionCall', 'InvalidIterator', 'InvalidMethodCall',
            'InvalidNamedArgument', 'InvalidPropertyAssignment', 'InvalidPropertyAssignmentValue', 'InvalidPropertyFetch',
            'InvalidReturnStatement', 'InvalidReturnType', 'InvalidTemplateParam', 'NullArgument', 'NullArrayOffset',
            'OverriddenFinalConstant', 'OverriddenFinalProperty', 'OverriddenInterfaceConstant', 'TooManyTemplateParams',
            'TraitMethodSignatureMismatch', 'UndefinedMethod', 'UndefinedPropertyAssignment', 'UndefinedPropertyFetch',
            'UndefinedThisPropertyFetch', 'WrongCaseFunction',
        ],
        7 => [
            'AbstractInstantiation', 'AssignmentToVoid', 'CircularReference', 'ConflictingReferenceConstraint',
            'ContinueOutsideLoop', 'InvalidOverride', 'InvalidTraversableImplementation', 'InvalidTypeImport',
            'MethodSignatureMismatch', 'NamedArgumentNotAllowed', 'NonVariableReferenceReturn', 'OverriddenMethodAccess',
            'ParamNameMismatch', 'PositionalArgumentNotAllowed', 'ReservedWord', 'UnhandledMatchCondition',
            'UninitializedProperty',
        ],
    ];

    /** The `mago analyze` code that takes over. */
    private const array CODES = [
        'AbstractInstantiation' => 'abstract-instantiation',
        'AbstractMethodCall' => 'invalid-static-method-call',
        'AmbiguousConstantInheritance' => 'ambiguous-constant-inheritance',
        'ArgumentTypeCoercion' => 'less-specific-argument',
        'CallableByReferenceMismatch' => 'reference-constraint-violation',
        'CircularReference' => 'invalid-extend',
        'ClassMustBeFinal' => 'class-must-be-final',
        'ConflictingReferenceConstraint' => 'conflicting-reference-constraint',
        'ConstructorSignatureMismatch' => 'incompatible-parameter-type',
        'ContinueOutsideLoop' => 'invalid-continue',
        'DeprecatedClass' => 'deprecated-class',
        'DeprecatedConstant' => 'deprecated-class-constant',
        'DeprecatedFunction' => 'deprecated-function',
        'DeprecatedInterface' => 'deprecated-class',
        'DeprecatedMethod' => 'deprecated-method',
        'DeprecatedProperty' => 'deprecated-property',
        'DeprecatedTrait' => 'deprecated-trait',
        'DocblockTypeContradiction' => 'docblock-type-contradiction',
        'DuplicateArrayKey' => 'duplicate-array-key',
        'DuplicateClass' => 'duplicate-definition',
        'DuplicateConstant' => 'semantics',
        'DuplicateEnumCase' => 'semantics',
        'DuplicateEnumCaseValue' => 'duplicate-enum-case-value',
        'DuplicateFunction' => 'duplicate-definition',
        'DuplicateMethod' => 'semantics',
        'DuplicateParam' => 'semantics',
        'DuplicateProperty' => 'semantics',
        'DynamicPropertyAssignment' => 'string-member-selector',
        'EmptyArrayAccess' => 'mismatched-array-index',
        'ExtensionRequirementViolation' => 'missing-required-parent',
        'FalsableReturnStatement' => 'falsable-return-statement',
        'FalseOperand' => 'false-operand',
        'HiddenGeneratorReturn' => 'hidden-generator-return',
        'ImplementationRequirementViolation' => 'missing-required-interface',
        'ImplementedParamTypeMismatch' => 'incompatible-parameter-type',
        'ImplementedReturnTypeMismatch' => 'incompatible-return-type',
        'ImplicitFloatToIntCast' => 'implicit-float-to-int-cast',
        'ImplicitToStringCast' => 'invalid-argument',
        'ImpureStaticVariable' => 'impure-static-variable',
        'InaccessibleClassConstant' => 'invalid-constant-access',
        'InaccessibleMethod' => 'invalid-method-access',
        'InaccessibleProperty' => 'invalid-property-read',
        'IncompatibleTypeParameters' => 'invalid-argument',
        'InheritorViolation' => 'invalid-extend',
        'InterfaceInstantiation' => 'interface-instantiation',
        'InvalidArgument' => 'invalid-argument',
        'InvalidArrayAccess' => 'invalid-array-access',
        'InvalidArrayAssignment' => 'invalid-array-access',
        'InvalidArrayOffset' => 'mismatched-array-index',
        'InvalidAttribute' => 'invalid-attribute-target',
        'InvalidCast' => 'invalid-type-cast',
        'InvalidCatch' => 'catch-type-not-throwable',
        'InvalidClass' => 'incorrect-class-like-casing',
        'InvalidClone' => 'invalid-clone',
        'InvalidConstantAssignmentValue' => 'invalid-constant-value',
        'InvalidDocblock' => 'invalid-docblock',
        'InvalidDocblockParamName' => 'invalid-param-tag',
        'InvalidEnumBackingType' => 'semantics',
        'InvalidEnumCaseValue' => 'invalid-enum-case-value',
        'InvalidEnumMethod' => 'semantics',
        'InvalidExtendClass' => 'extend-final-class',
        'InvalidFalsableReturnType' => 'invalid-return-statement',
        'InvalidFunctionCall' => 'invalid-callable',
        'InvalidGlobal' => 'invalid-global',
        'InvalidInterfaceImplementation' => 'invalid-implement',
        'InvalidIterator' => 'invalid-iterator',
        'InvalidMethodCall' => 'invalid-method-access',
        'InvalidNamedArgument' => 'invalid-named-argument',
        'InvalidNullableReturnType' => 'invalid-return-statement',
        'InvalidOperand' => 'invalid-operand',
        'InvalidOverride' => 'invalid-override-attribute',
        'InvalidParamDefault' => 'invalid-parameter-default-value',
        'InvalidParent' => 'semantics',
        'InvalidPassByReference' => 'invalid-pass-by-reference',
        'InvalidPropertyAssignment' => 'invalid-property-access',
        'InvalidPropertyAssignmentValue' => 'invalid-property-assignment-value',
        'InvalidPropertyFetch' => 'invalid-property-access',
        'InvalidReturnStatement' => 'invalid-return-statement',
        'InvalidReturnType' => 'invalid-return-statement',
        'InvalidScalarArgument' => 'invalid-argument',
        'InvalidScope' => 'undefined-variable',
        'InvalidStaticInvocation' => 'invalid-static-method-access',
        'InvalidTemplateParam' => 'invalid-template-parameter',
        'InvalidThrow' => 'invalid-throw',
        'InvalidToString' => 'invalid-return-statement',
        'InvalidTraversableImplementation' => 'invalid-implement',
        'InvalidTypeImport' => 'invalid-import-type',
        'LessSpecificImplementedReturnType' => 'incompatible-return-type',
        'LessSpecificReturnStatement' => 'less-specific-return-statement',
        'LessSpecificReturnType' => 'overly-wide-return-type',
        'MethodSignatureMismatch' => 'incompatible-parameter-type',
        'MethodSignatureMustOmitReturnType' => 'semantics',
        'MismatchingDocblockParamType' => 'docblock-type-mismatch',
        'MismatchingDocblockPropertyType' => 'docblock-type-mismatch',
        'MismatchingDocblockReturnType' => 'docblock-type-mismatch',
        'MissingClassConstType' => 'missing-constant-type',
        'MissingClosureParamType' => 'missing-parameter-type',
        'MissingClosureReturnType' => 'missing-return-type',
        'MissingConstructor' => 'missing-constructor',
        'MissingDependency' => 'non-existent-class-like',
        'MissingDocblockType' => 'invalid-docblock',
        'MissingIterableValueType' => 'imprecise-type',
        'MissingOverrideAttribute' => 'missing-override-attribute',
        'MissingParamType' => 'missing-parameter-type',
        'MissingPropertyType' => 'missing-property-type',
        'MissingReturnType' => 'missing-return-type',
        'MissingTemplateParam' => 'missing-template-parameter',
        'MissingThrowsDocblock' => 'unhandled-thrown-type',
        'MixedArgument' => 'mixed-argument',
        'MixedArgumentTypeCoercion' => 'less-specific-nested-argument-type',
        'MixedArrayAccess' => 'mixed-array-access',
        'MixedArrayAssignment' => 'mixed-array-assignment',
        'MixedArrayOffset' => 'mixed-array-index',
        'MixedAssignment' => 'mixed-assignment',
        'MixedClone' => 'mixed-clone',
        'MixedFunctionCall' => 'invalid-callable',
        'MixedMethodCall' => 'mixed-method-access',
        'MixedOperand' => 'mixed-operand',
        'MixedPropertyAssignment' => 'mixed-property-access',
        'MixedPropertyFetch' => 'mixed-property-access',
        'MixedPropertyTypeCoercion' => 'mixed-property-type-coercion',
        'MixedReturnStatement' => 'mixed-return-statement',
        'MixedReturnTypeCoercion' => 'less-specific-nested-return-statement',
        'MoreSpecificImplementedParamType' => 'incompatible-parameter-type',
        'MoreSpecificReturnType' => 'less-specific-return-statement',
        'NamedArgumentNotAllowed' => 'named-argument-not-allowed',
        'NoEnumProperties' => 'semantics',
        'NoInterfaceProperties' => 'non-existent-property',
        'NoValue' => 'impossible-assignment',
        'NonInvariantDocblockPropertyType' => 'incompatible-property-type',
        'NonInvariantPropertyType' => 'incompatible-property-type',
        'NonVariableReferenceReturn' => 'invalid-return-statement',
        'NullArgument' => 'null-argument',
        'NullArrayAccess' => 'null-array-access',
        'NullArrayOffset' => 'null-array-index',
        'NullFunctionCall' => 'invalid-callable',
        'NullIterator' => 'null-iterator',
        'NullOperand' => 'null-operand',
        'NullPropertyAssignment' => 'null-property-access',
        'NullPropertyFetch' => 'null-property-access',
        'NullReference' => 'method-access-on-null',
        'NullableReturnStatement' => 'invalid-return-statement',
        'OverriddenFinalConstant' => 'override-final-constant',
        'OverriddenFinalProperty' => 'override-final-property',
        'OverriddenMethodAccess' => 'incompatible-visibility',
        'OverriddenPropertyAccess' => 'incompatible-property-access',
        'ParamNameMismatch' => 'incompatible-parameter-name',
        'ParentNotFound' => 'invalid-parent-type',
        'ParseError' => 'parse',
        'PossibleRawObjectIteration' => 'non-iterable-object-iteration',
        'PossiblyFalseArgument' => 'possibly-false-argument',
        'PossiblyFalseIterator' => 'possibly-false-iterator',
        'PossiblyFalseOperand' => 'possibly-false-operand',
        'PossiblyFalsePropertyAssignmentValue' => 'invalid-property-assignment-value',
        'PossiblyFalseReference' => 'invalid-method-access',
        'PossiblyInvalidArgument' => 'possibly-invalid-argument',
        'PossiblyInvalidArrayAccess' => 'possibly-invalid-array-access',
        'PossiblyInvalidArrayAssignment' => 'possibly-invalid-array-access',
        'PossiblyInvalidArrayOffset' => 'undefined-int-array-index',
        'PossiblyInvalidCast' => 'invalid-type-cast',
        'PossiblyInvalidClone' => 'possibly-invalid-clone',
        'PossiblyInvalidFunctionCall' => 'invalid-callable',
        'PossiblyInvalidIterator' => 'possibly-invalid-iterator',
        'PossiblyInvalidMethodCall' => 'invalid-method-access',
        'PossiblyInvalidOperand' => 'possibly-invalid-operand',
        'PossiblyInvalidPropertyAssignment' => 'invalid-property-access',
        'PossiblyInvalidPropertyAssignmentValue' => 'invalid-property-assignment-value',
        'PossiblyInvalidPropertyFetch' => 'invalid-property-access',
        'PossiblyNullArgument' => 'possibly-null-argument',
        'PossiblyNullArrayAccess' => 'possibly-null-array-access',
        'PossiblyNullArrayOffset' => 'possibly-null-array-index',
        'PossiblyNullFunctionCall' => 'invalid-callable',
        'PossiblyNullIterator' => 'possibly-null-iterator',
        'PossiblyNullOperand' => 'possibly-null-operand',
        'PossiblyNullPropertyAssignment' => 'possibly-null-property-access',
        'PossiblyNullPropertyAssignmentValue' => 'invalid-property-assignment-value',
        'PossiblyNullPropertyFetch' => 'possibly-null-property-access',
        'PossiblyNullReference' => 'possible-method-access-on-null',
        'PossiblyUndefinedArrayOffset' => 'possibly-undefined-string-array-index',
        'PossiblyUndefinedGlobalVariable' => 'possibly-undefined-variable',
        'PossiblyUndefinedIntArrayOffset' => 'possibly-undefined-int-array-index',
        'PossiblyUndefinedMethod' => 'non-existent-method',
        'PossiblyUndefinedStringArrayOffset' => 'possibly-undefined-string-array-index',
        'PossiblyUndefinedVariable' => 'possibly-undefined-variable',
        'PossiblyUnusedParam' => 'unused-parameter',
        'PropertyNotSetInConstructor' => 'uninitialized-property',
        'PropertyTypeCoercion' => 'property-type-coercion',
        'RawObjectIteration' => 'non-iterable-object-iteration',
        'RedundantCast' => 'redundant-cast',
        'RedundantCastGivenDocblockType' => 'redundant-cast',
        'RedundantCondition' => 'redundant-condition',
        'RedundantConditionGivenDocblockType' => 'redundant-condition-given-docblock-type',
        'RedundantIdentityWithTrue' => 'redundant-comparison',
        'ReferenceConstraintViolation' => 'reference-constraint-violation',
        'ReferenceReusedFromConfusingScope' => 'reference-reused-from-confusing-scope',
        'ReservedWord' => 'non-existent-class-like',
        'RiskyCast' => 'array-to-int-cast',
        'TooFewArguments' => 'too-few-arguments',
        'TooManyArguments' => 'too-many-arguments',
        'TooManyTemplateParams' => 'excess-template-parameter',
        'TraitMethodSignatureMismatch' => 'incompatible-parameter-type',
        'TypeDoesNotContainNull' => 'impossible-condition',
        'TypeDoesNotContainType' => 'impossible-condition',
        'UndefinedAttributeClass' => 'non-existent-attribute-class',
        'UndefinedClass' => 'non-existent-class',
        'UndefinedConstant' => 'non-existent-constant',
        'UndefinedDocblockClass' => 'non-existent-class-like',
        'UndefinedFunction' => 'non-existent-function',
        'UndefinedGlobalVariable' => 'undefined-variable',
        'UndefinedInterface' => 'invalid-extend',
        'UndefinedInterfaceMethod' => 'non-existent-method',
        'UndefinedMagicMethod' => 'non-documented-method',
        'UndefinedMagicPropertyAssignment' => 'non-documented-property',
        'UndefinedMagicPropertyFetch' => 'non-documented-property',
        'UndefinedMethod' => 'non-existent-method',
        'UndefinedPropertyAssignment' => 'non-existent-property',
        'UndefinedPropertyFetch' => 'non-existent-property',
        'UndefinedThisPropertyAssignment' => 'non-existent-property',
        'UndefinedThisPropertyFetch' => 'non-existent-property',
        'UndefinedTrait' => 'non-existent-class-like',
        'UndefinedVariable' => 'undefined-variable',
        'UnevaluatedCode' => 'unevaluated-code',
        'UnhandledMatchCondition' => 'match-not-exhaustive',
        'UnimplementedAbstractMethod' => 'unimplemented-abstract-method',
        'UnimplementedInterfaceMethod' => 'unimplemented-abstract-method',
        'UninitializedProperty' => 'uninitialized-property',
        'UnnecessaryVarAnnotation' => 'redundant-docblock-type',
        'UnresolvableConstant' => 'non-existent-class-constant',
        'UnsafeInstantiation' => 'unsafe-instantiation',
        'UnusedClosureParam' => 'unused-parameter',
        'UnusedDocblockParam' => 'invalid-param-tag',
        'UnusedFunctionCall' => 'unused-statement',
        'UnusedMethod' => 'unused-method',
        'UnusedMethodCall' => 'unused-method-call',
        'UnusedParam' => 'unused-parameter',
        'UnusedProperty' => 'unused-property',
        'WrongCaseFunction' => 'incorrect-function-casing',
    ];

    /**
     * The other codes Mago gives the same problem, found by the parity run on Kimai: the two tools draw the line
     * between a wrong type, a possibly wrong one and a less specific one at different places.
     */
    private const array OTHER_CODES = [
        'DocblockTypeContradiction' => ['impossible-condition', 'redundant-condition-given-docblock-type'],
        'ImplicitToStringCast' => ['implicit-to-string-cast'],
        'InvalidArgument' => ['possibly-invalid-argument'],
        'InvalidOperand' => ['array-to-string-conversion'],
        'LessSpecificReturnStatement' => ['invalid-return-statement'],
        'MixedArgumentTypeCoercion' => ['less-specific-argument'],
        'MixedPropertyTypeCoercion' => ['property-type-coercion'],
        'MixedReturnTypeCoercion' => ['less-specific-return-statement', 'mixed-return-statement'],
        'MoreSpecificReturnType' => ['invalid-return-statement'],
        'NoValue' => ['no-value'],
        'PossiblyInvalidArrayOffset' => ['mismatched-array-index'],
        'PossiblyInvalidOperand' => ['array-to-string-conversion'],
        'PossiblyNullArrayAssignment' => ['mixed-array-assignment'],
        'PropertyTypeCoercion' => ['invalid-property-assignment-value'],
        'RedundantCondition' => ['redundant-logical-operation', 'redundant-null-coalesce'],
        'TypeDoesNotContainNull' => ['redundant-null-coalesce'],
        'UndefinedClass' => ['non-existent-class-like'],
    ];

    /** The `mago lint` rule that takes over; ForbiddenCode has several. */
    private const array LINT_RULES = [
        'ContinueTargetingSwitch' => 'switch-continue-to-break',
        'LooseEqualityComparison' => 'identity-comparison',
        'MissingStrictParameter' => 'strict-behavior',
        'RedundantNullsafeOperator' => 'no-redundant-nullsafe',
    ];

    /** The [analyzer] settings a code needs to be reported. */
    private const array SETTINGS = [
        'ClassMustBeFinal' => ['enforce-class-finality'],
        'InvalidClass' => ['check-name-casing'],
        'LessSpecificReturnType' => ['find-overly-wide-return-types'],
        'MissingClassConstType' => ['check-missing-type-hints'],
        'MissingClosureParamType' => ['check-missing-type-hints', 'check-closure-missing-type-hints', 'check-arrow-function-missing-type-hints'],
        'MissingClosureReturnType' => ['check-missing-type-hints', 'check-closure-missing-type-hints', 'check-arrow-function-missing-type-hints'],
        'MissingConstructor' => ['check-property-initialization'],
        'MissingIterableValueType' => ['check-missing-type-hints'],
        'MissingOverrideAttribute' => ['check-missing-override'],
        'MissingParamType' => ['check-missing-type-hints'],
        'MissingPropertyType' => ['check-missing-type-hints'],
        'MissingReturnType' => ['check-missing-type-hints'],
        'MissingThrowsDocblock' => ['check-throws'],
        'PossiblyUndefinedIntArrayOffset' => ['strict-array-index-existence'],
        'PossiblyUndefinedStringArrayOffset' => ['strict-array-index-existence'],
        'PossiblyUnusedParam' => ['find-unused-parameters'],
        'PropertyNotSetInConstructor' => ['check-property-initialization'],
        'RedundantIdentityWithTrue' => ['no-boolean-literal-comparison'],
        'UninitializedProperty' => ['check-property-initialization'],
        'UnusedClosureParam' => ['find-unused-parameters'],
        'UnusedFunctionCall' => ['find-unused-expressions'],
        'UnusedMethod' => ['find-unused-definitions'],
        'UnusedMethodCall' => ['find-unused-expressions'],
        'UnusedParam' => ['find-unused-parameters'],
        'UnusedProperty' => ['find-unused-definitions'],
        'WrongCaseFunction' => ['check-name-casing'],
    ];

    /** What the report says of an issue. */
    private const array NOTES = [
        'CallableByReferenceMismatch' => 'Reported on the by-reference parameter, not on the callable passed.',
        'CliOnlyCall' => '`@psalm-cli-only`.',
        'CliOnlyInstancesUnguarded' => '`@psalm-cli-only`.',
        'ComplexFunction' => 'The linter\'s `cyclomatic-complexity` is related: another metric; no sample in Psalm\'s docs.',
        'ComplexMethod' => 'The linter\'s `cyclomatic-complexity` is related: another metric; no sample in Psalm\'s docs.',
        'DeprecatedInterface' => 'Other deprecations are reported; implementing a `@deprecated` interface is not.',
        'DynamicPropertyAssignment' => 'Warns about the non-literal selector, not about creating a property.',
        'IfThisIsMismatch' => '`@psalm-if-this-is`.',
        'ImplicitToStringCast' => 'Mago rejects any object for a `string` parameter, `__toString()` or not.',
        'LooseEqualityComparison' => 'Psalm accepts `==` between dates and other objects compared by value; Mago reports it.',
        'MissingExtensionRequirement' => 'PHP extension requirements.',
        'PossiblyInvalidArrayOffset' => 'Only the array side of the union is checked.',
        'PossiblyNullArrayAssignment' => 'Reported as an assignment on `mixed`, so only while Psalm looks for mixed issues.',
        'TaintedEval' => 'The linter\'s `no-eval` is related: flags every `eval`, tainted or not.',
        'TaintedHtml' => 'The linter\'s `tainted-data-to-sink` is related: a superglobal passed straight to `echo`/`print` only; Mago has the code, but does not report the example of Psalm\'s documentation.',
        'TaintedStackTrace' => 'The linter\'s `sensitive-parameter` is related: asks for `#[SensitiveParameter]`, does not follow the data.',
        'UnusedReturnValue' => 'The linter\'s `no-unused-return-value` is related: flags the call that drops a value, not the function whose value nobody reads.',
        'UnusedVariable' => 'Unused code; lint `no-dead-store` follows linear flow only.',
    ];

    /** The notes of whole families Mago does not cover. */
    private const array FAMILIES = [
        'Mago has the code, but does not report the example of Psalm\'s documentation.' => [
            'ContinueTargetingSwitch', 'InvalidDocblock', 'MissingConstructor', 'MixedArrayOffset',
            'PropertyNotSetInConstructor', 'UninitializedProperty', 'UnusedMethodCall',
        ],
        'Immutability.' => [
            'ImmutableDependency', 'MissingImmutableAnnotation', 'MissingInterfaceImmutableAnnotation', 'MutableDependency',
        ],
        'Purity.' => [
            'ImpureByReferenceAssignment', 'ImpureFunctionCall', 'ImpureGlobalVariable', 'ImpureMethodCall',
            'ImpurePropertyAssignment', 'ImpurePropertyFetch', 'ImpureStaticProperty', 'ImpureVariable',
            'MissingAbstractPureAnnotation', 'MissingPureAnnotation',
        ],
        'Security heuristic.' => [
            'InsecureCookie', 'WeakCipher', 'WeakHash', 'WeakRandom', 'XmlExternalEntity',
        ],
        '`@internal`.' => [
            'InternalClass', 'InternalFunction', 'InternalMethod', 'InternalProperty',
        ],
        'Unused code.' => [
            'PossiblyUnusedMethod', 'PossiblyUnusedProperty', 'PossiblyUnusedReturnValue', 'UnusedClass', 'UnusedConstructor',
            'UnusedForeachValue',
        ],
        'Taint analysis.' => [
            'TaintedCallable', 'TaintedCookie', 'TaintedCustom', 'TaintedExtract', 'TaintedFile', 'TaintedHardcodedSecret',
            'TaintedHeader', 'TaintedHtmlAttribute', 'TaintedInclude', 'TaintedLdap', 'TaintedLlmPrompt', 'TaintedNosql',
            'TaintedPii', 'TaintedRedirect', 'TaintedSSRF', 'TaintedShell', 'TaintedSleep', 'TaintedSql', 'TaintedSystemSecret',
            'TaintedTextWithQuotes', 'TaintedTimingComparison', 'TaintedUnserialize', 'TaintedUrlComponent', 'TaintedUrlPath',
            'TaintedUrlScheme', 'TaintedUserSecret', 'TaintedXpath',
        ],
    ];

    /**
     * @return list<string>
     */
    public static function issues(): array
    {
        return array_merge(...self::LEVELS);
    }

    public static function knows(string $issue): bool
    {
        return \in_array($issue, self::issues(), true) || \in_array($issue, self::PSALM_ONLY, true);
    }

    /**
     * Whether Psalm fails on the issue at this errorLevel when no handler says otherwise. A higher level is looser.
     */
    public static function isErrorAt(string $issue, int $errorLevel): bool
    {
        foreach (self::LEVELS as $level => $issues) {
            if (\in_array($issue, $issues, true)) {
                return self::ALWAYS === $level || $errorLevel <= $level;
            }
        }

        return true;
    }

    /**
     * @return string|null the `mago analyze` code
     */
    public static function code(string $issue): ?string
    {
        return self::CODES[$issue] ?? null;
    }

    /**
     * The codes that stay on for the issue: its own, and the others no issue has as its own. The rest go
     * with the issue they belong to.
     *
     * @return list<string>
     */
    public static function keptCodes(string $issue): array
    {
        return [...isset(self::CODES[$issue]) ? [self::CODES[$issue]] : [], ...array_values(array_diff(self::OTHER_CODES[$issue] ?? [], self::CODES))];
    }

    /**
     * @return list<string> every `mago analyze` code and `mago lint` rule that may report the issue
     */
    public static function reportedAs(string $issue): array
    {
        return array_values(array_unique([...self::translation($issue)->magoCodes(), ...self::OTHER_CODES[$issue] ?? []]));
    }

    public static function isMixed(string $issue): bool
    {
        return str_starts_with($issue, 'Mixed');
    }

    /**
     * The issue whose handler also decides for this one, as Psalm's Config::getParentIssueType() names it.
     */
    public static function parent(string $issue): ?string
    {
        if (\array_key_exists($issue, self::PARENTS)) {
            return self::PARENTS[$issue];
        }
        if (str_starts_with($issue, 'Possibly')) {
            $stripped = (string) preg_replace('/^Possibly(False|Null)?/', '', $issue, 1);

            return str_contains($stripped, 'Invalid') || str_starts_with($stripped, 'Un') ? $stripped : 'Invalid'.$stripped;
        }
        if (str_starts_with($issue, 'Tainted')) {
            return 'TaintedInput';
        }
        if (1 === preg_match('/^(False|Null)[A-Z]/', $issue) && !str_contains($issue, 'Reference')) {
            return (string) preg_replace('/^(False|Null)/', 'Invalid', $issue, 1);
        }

        return null;
    }

    /**
     * @param list<string> $lintExcludes       where the linter must not report the issue
     * @param list<string> $forbiddenFunctions the configuration's, for ForbiddenCode
     */
    public static function translation(string $issue, array $lintExcludes = [], array $forbiddenFunctions = []): Translation
    {
        $notes = self::notes($issue);
        $options = ['enabled' => true, 'level' => 'Error'] + ([] === $lintExcludes ? [] : ['exclude' => $lintExcludes]);

        if ('ForbiddenCode' === $issue) {
            return new Translation($issue, Status::Approximate, [
                // What Psalm forbids on its own, then what the configuration adds.
                'disallowed-functions' => $options + ['functions' => array_values(array_unique(['shell_exec', 'var_dump', ...$forbiddenFunctions]))],
                'no-shell-execute-string' => $options,
            ], notes: $notes);
        }
        if (isset(self::LINT_RULES[$issue])) {
            return new Translation($issue, Status::Approximate, [self::LINT_RULES[$issue] => $options], notes: $notes);
        }
        if (isset(self::CODES[$issue])) {
            return new Translation($issue, Status::Approximate, analyzerCodes: self::keptCodes($issue), analyzerSettings: array_fill_keys(self::SETTINGS[$issue] ?? [], true), notes: $notes);
        }

        return Translation::missing($issue, ...$notes);
    }

    /**
     * @return list<string>
     */
    private static function notes(string $issue): array
    {
        if (isset(self::NOTES[$issue])) {
            return [self::NOTES[$issue]];
        }

        return array_keys(array_filter(self::FAMILIES, static fn (array $issues): bool => \in_array($issue, $issues, true)));
    }
}
