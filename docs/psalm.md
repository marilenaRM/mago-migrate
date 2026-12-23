# Psalm issues and Mago

The table `mago-migrate psalm` translates a configuration with: for every issue Psalm reports, it
records whether Mago reports the same problem, under which code, and what is missing.

## How it was measured

Every issue page of Psalm's documentation (`docs/running_psalm/issues/` in vimeo/psalm 7.43) shows
an example. The first `php` block of each page ran through `mago analyze` and `mago lint`, the Mago
`composer.lock` pins, alone in its own workspace, twice:

- with the analyzer options that find more without changing types: `find-unused-definitions`,
  `find-unused-expressions`, `find-unused-parameters`, `check-throws`, `check-missing-type-hints`,
  `check-property-initialization`, `analyze-dead-code`, `check-name-casing`,
  `find-overly-wide-return-types`;
- then with the strict options on as well: `enforce-class-finality`, `check-missing-override`,
  `strict-array-index-existence`, `strict-list-index-checks`, `no-boolean-literal-comparison`,
  `check-closure-missing-type-hints` and the other checks of `[analyzer]`.

Each Psalm issue then gets a status:

- **equivalent**: Mago reports the example with a code that means the same thing;
- **partial**: Mago reports something related, or has a code for it that the example does not trigger;
- **none**: nothing Mago reports is about it;
- **Psalm-specific**: Psalm's own configuration, baseline, plugin API or debugging annotations.

One example per issue shows that Mago covers the case, not that it agrees with Psalm on real code.
Psalm was not run on the examples: they are its own documentation. Eight pages have no example; their
status comes from the issue's description.

## Results

| Status         | Issues  |
|----------------|--------:|
| equivalent     | 228     |
| partial        | 21      |
| none           | 93      |
| Psalm-specific | 9       |
| **total**      | **351** |

Only 85 issues share their name with a Mago code. Most equivalents are renamed: `Undefined*` →
`non-existent-*`, `*ArrayOffset` → `*-array-index`, `*PropertyFetch` and `*PropertyAssignment` →
`*-property-access`, signature mismatches → `incompatible-*`. Several Psalm issues fold into one
Mago code: `invalid-return-statement` stands for seven of them. Duplicate declarations and most enum
errors are PHP compile errors, which Mago reports as `semantics`.

### What Mago does not cover

| Family              | Issues | Note |
|---------------------|-------:|------|
| Taint analysis      | 27 | `Tainted*`. Three more are partial through linter rules that look at one expression, not at where the data comes from (`no-eval`, `sensitive-parameter`, `tainted-data-to-sink`). Mago removed its data-flow analysis (upstream commit `c47a1b62a`). |
| Purity              | 10 | `Impure*`, `Missing*PureAnnotation`. Of Psalm's purity issues, Mago reports `impure-static-variable` only. |
| Unused code         | 7  | Unused classes, constructors, `foreach` values, variables, and the `PossiblyUnused*` members. Mago reports the examples' unused methods, properties, parameters and statements. The linter's `no-dead-store` covers straight-line code only. |
| Security heuristics | 5  | `WeakCipher`, `WeakHash`, `WeakRandom`, `InsecureCookie`, `XmlExternalEntity`. `disallowed-functions` can forbid the functions, without Psalm's look at the arguments. |
| Immutability        | 4  | `@psalm-immutable` and its dependencies. |
| `@internal`         | 4  | `InternalClass`, `InternalFunction`, `InternalMethod`, `InternalProperty`. |
| Psalm annotations   | 4  | `@psalm-cli-only` (2), `@psalm-if-this-is`, PHP extension requirements. |
| Single checks       | 32 | Listed in the table below, among them `AssignmentToVoid`, `RiskyTruthyFalsyComparison`, `ParadoxicalCondition`, `UncaughtThrowInGlobalScope`, `InvalidLiteralArgument`, `LessSpecificClassConstantType`. |

## What is left to do

1. ~~A `psalm` source.~~ Done: `mago-migrate psalm <psalm.xml>`, described in the README. `mago.toml` can
   express Psalm's levels per issue and per directory, through `[analyzer] ignore` entries limited to
   paths. It has no exception to an ignored path: an issue that is an error again below a suppressed
   directory needs the rest of that directory listed.
2. ~~`parity psalm`.~~ Done, see the README.
3. ~~A parity run on real code.~~ Done on Kimai: the README has the figures. It showed that Mago gives some
   issues another code than on the examples (`implicit-to-string-cast` for `ImplicitToStringCast`,
   `invalid-return-statement` for `LessSpecificReturnStatement`…): `IssueMapping::OTHER_CODES` lists them, and the
   migration keeps on those that belong to no other issue. The widest gaps left with a code in the table are
   `ArgumentTypeCoercion`, `InvalidOperand`, `InvalidArgument`, `MixedMethodCall` and `UnusedProperty`.
4. **The partial issues whose Mago code exists but stays silent on the example.** On Kimai, `MixedArrayOffset`,
   `PropertyNotSetInConstructor` and `MissingConstructor` do match: only the example is missed. `UnusedMethodCall`,
   `DeprecatedInterface` and `InvalidDocblock` do not (0 of 6, 4 and 1), with the settings the migration turns on: the checks miss
   the case. `UninitializedProperty` did not come up.
5. **The gaps, cheapest first:**
   - `@internal` and the security heuristics need the AST and the types only: they fit an analyzer
     plugin, like the PHPMD extension.
   - Unused classes and constructors need references across the codebase, which a plugin gets from
     `Codebase`. Unused variables and `foreach` values need a flow pass of their own.
   - Purity and immutability need to know what every called function does, beyond the one issue
     Mago reports.
   - Taint analysis needs inter-procedural data flow, which Mago's per-expression types do not carry.
     It stays with `psalm --taint-analysis`.

## Issues newer than the table

Psalm 7.48 has six more issues, measured the same way: `LooseEqualityComparison` (linter
`identity-comparison`), `MissingStrictParameter` (linter `strict-behavior`) and `MissingIterableValueType`
(`imprecise-type`, with `check-missing-type-hints = true`) have a counterpart; `MissingTypeArguments`,
`PossiblyUndefinedStringOffset` and `UnanalyzedCode` have none.

## Full table

Codes prefixed with "linter" come from `mago lint`; the others from `mago analyze`.

| Psalm issue | Status | Mago | Note |
|---|---|---|---|
| `AbstractInstantiation` | equivalent | `abstract-instantiation` |  |
| `AbstractMethodCall` | equivalent | `invalid-static-method-call` |  |
| `AmbiguousConstantInheritance` | equivalent | `ambiguous-constant-inheritance` |  |
| `ArgumentTypeCoercion` | equivalent | `less-specific-argument` |  |
| `AssignmentToVoid` | none | — |  |
| `CallableByReferenceMismatch` | partial | `reference-constraint-violation` | reported on the by-reference parameter, not on the callable passed |
| `CheckType` | Psalm-specific | — | `@psalm-check-type` |
| `CircularReference` | equivalent | `invalid-extend` |  |
| `ClassMustBeFinal` | equivalent | `class-must-be-final` | needs `enforce-class-finality = true` |
| `CliOnlyCall` | none | — | `@psalm-cli-only` |
| `CliOnlyInstancesUnguarded` | none | — | `@psalm-cli-only` |
| `ComplexFunction` | partial | linter `cyclomatic-complexity` | another metric; no sample in Psalm's docs |
| `ComplexMethod` | partial | linter `cyclomatic-complexity` | another metric; no sample in Psalm's docs |
| `ConfigIssue` | Psalm-specific | — | Psalm configuration |
| `ConflictingReferenceConstraint` | equivalent | `conflicting-reference-constraint` |  |
| `ConstantDeclarationInTrait` | none | — |  |
| `ConstructorSignatureMismatch` | equivalent | `incompatible-parameter-type` |  |
| `ContinueOutsideLoop` | equivalent | `invalid-continue` |  |
| `ContinueTargetingSwitch` | partial | linter `switch-continue-to-break` | the sample is not reported |
| `DeprecatedClass` | equivalent | `deprecated-class` |  |
| `DeprecatedConstant` | equivalent | `deprecated-class-constant` |  |
| `DeprecatedFunction` | equivalent | `deprecated-function` |  |
| `DeprecatedInterface` | partial | `deprecated-class` | other deprecations are reported; implementing a `@deprecated` interface is not |
| `DeprecatedMethod` | equivalent | `deprecated-method` |  |
| `DeprecatedProperty` | equivalent | `deprecated-property` |  |
| `DeprecatedSyntax` | none | — |  |
| `DeprecatedTrait` | equivalent | `deprecated-trait` |  |
| `DirectConstructorCall` | none | — |  |
| `DocblockTypeContradiction` | equivalent | `docblock-type-contradiction` |  |
| `DuplicateArrayKey` | equivalent | `duplicate-array-key` |  |
| `DuplicateClass` | equivalent | `duplicate-definition` |  |
| `DuplicateConstant` | equivalent | `semantics` |  |
| `DuplicateEnumCase` | equivalent | `semantics` |  |
| `DuplicateEnumCaseValue` | equivalent | `duplicate-enum-case-value` |  |
| `DuplicateFunction` | equivalent | `duplicate-definition` |  |
| `DuplicateMethod` | equivalent | `semantics` |  |
| `DuplicateParam` | equivalent | `semantics` |  |
| `DuplicateProperty` | equivalent | `semantics` |  |
| `DynamicPropertyAssignment` | partial | `string-member-selector` | warns about the non-literal selector, not about creating a property |
| `EmptyArrayAccess` | equivalent | `mismatched-array-index` |  |
| `ExtensionRequirementViolation` | equivalent | `missing-required-parent` |  |
| `FalsableReturnStatement` | equivalent | `falsable-return-statement` |  |
| `FalseOperand` | equivalent | `false-operand` |  |
| `ForbiddenCode` | equivalent | linter `no-debug-symbols` | other functions through `disallowed-functions` |
| `HiddenGeneratorReturn` | equivalent | `hidden-generator-return` |  |
| `IfThisIsMismatch` | none | — | `@psalm-if-this-is` |
| `ImmutableDependency` | none | — | immutability |
| `ImplementationRequirementViolation` | equivalent | `missing-required-interface` |  |
| `ImplementedParamTypeMismatch` | equivalent | `incompatible-parameter-type` |  |
| `ImplementedReturnTypeMismatch` | equivalent | `incompatible-return-type` |  |
| `ImplicitFloatToIntCast` | equivalent | `implicit-float-to-int-cast` |  |
| `ImplicitToStringCast` | equivalent | `invalid-argument` | Mago rejects any object for a `string` parameter, `__toString()` or not |
| `ImpureByReferenceAssignment` | none | — | purity |
| `ImpureFunctionCall` | none | — | purity |
| `ImpureGlobalVariable` | none | — | purity |
| `ImpureMethodCall` | none | — | purity |
| `ImpurePropertyAssignment` | none | — | purity |
| `ImpurePropertyFetch` | none | — | purity |
| `ImpureStaticProperty` | none | — | purity |
| `ImpureStaticVariable` | equivalent | `impure-static-variable` |  |
| `ImpureVariable` | none | — | purity |
| `InaccessibleClassConstant` | equivalent | `invalid-constant-access` |  |
| `InaccessibleMethod` | equivalent | `invalid-method-access` |  |
| `InaccessibleProperty` | equivalent | `invalid-property-read` |  |
| `IncompatibleTypeParameters` | equivalent | `invalid-argument` |  |
| `InheritorViolation` | equivalent | `invalid-extend` |  |
| `InsecureCookie` | none | — | security heuristic |
| `IntMaskComparison` | none | — |  |
| `InterfaceInstantiation` | equivalent | `interface-instantiation` |  |
| `InternalClass` | none | — | `@internal` |
| `InternalFunction` | none | — | `@internal` |
| `InternalMethod` | none | — | `@internal` |
| `InternalProperty` | none | — | `@internal` |
| `InvalidArgument` | equivalent | `invalid-argument` |  |
| `InvalidArrayAccess` | equivalent | `invalid-array-access` |  |
| `InvalidArrayAssignment` | equivalent | `invalid-array-access` |  |
| `InvalidArrayOffset` | equivalent | `mismatched-array-index` |  |
| `InvalidAttribute` | equivalent | `invalid-attribute-target` |  |
| `InvalidCast` | equivalent | `invalid-type-cast` |  |
| `InvalidCatch` | equivalent | `catch-type-not-throwable` |  |
| `InvalidClass` | equivalent | `incorrect-class-like-casing` |  |
| `InvalidClassConstantType` | none | — |  |
| `InvalidClone` | equivalent | `invalid-clone` |  |
| `InvalidConstantAssignmentValue` | equivalent | `invalid-constant-value` |  |
| `InvalidDocblock` | partial | `invalid-docblock` | the code exists; the sample is not reported |
| `InvalidDocblockParamName` | equivalent | `invalid-param-tag` |  |
| `InvalidEnumBackingType` | equivalent | `semantics` |  |
| `InvalidEnumCaseValue` | equivalent | `invalid-enum-case-value` |  |
| `InvalidEnumMethod` | equivalent | `semantics` |  |
| `InvalidExtendClass` | equivalent | `extend-final-class` |  |
| `InvalidFalsableReturnType` | equivalent | `invalid-return-statement` |  |
| `InvalidFunctionCall` | equivalent | `invalid-callable` |  |
| `InvalidGlobal` | equivalent | `invalid-global` |  |
| `InvalidInterfaceImplementation` | equivalent | `invalid-implement` |  |
| `InvalidIterator` | equivalent | `invalid-iterator` |  |
| `InvalidLiteralArgument` | none | — |  |
| `InvalidMethodCall` | equivalent | `invalid-method-access` |  |
| `InvalidNamedArgument` | equivalent | `invalid-named-argument` |  |
| `InvalidNullableReturnType` | equivalent | `invalid-return-statement` |  |
| `InvalidOperand` | equivalent | `invalid-operand` |  |
| `InvalidOverride` | equivalent | `invalid-override-attribute` |  |
| `InvalidParamDefault` | equivalent | `invalid-parameter-default-value` |  |
| `InvalidParent` | equivalent | `semantics` |  |
| `InvalidPassByReference` | equivalent | `invalid-pass-by-reference` |  |
| `InvalidPropertyAssignment` | equivalent | `invalid-property-access` |  |
| `InvalidPropertyAssignmentValue` | equivalent | `invalid-property-assignment-value` |  |
| `InvalidPropertyFetch` | equivalent | `invalid-property-access` |  |
| `InvalidReturnStatement` | equivalent | `invalid-return-statement` |  |
| `InvalidReturnType` | equivalent | `invalid-return-statement` |  |
| `InvalidScalarArgument` | equivalent | `invalid-argument` |  |
| `InvalidScope` | equivalent | `undefined-variable` |  |
| `InvalidStaticInvocation` | equivalent | `invalid-static-method-access` |  |
| `InvalidStringClass` | none | — |  |
| `InvalidTemplateParam` | equivalent | `invalid-template-parameter` |  |
| `InvalidThrow` | equivalent | `invalid-throw` |  |
| `InvalidToString` | equivalent | `invalid-return-statement` |  |
| `InvalidTraversableImplementation` | equivalent | `invalid-implement` |  |
| `InvalidTypeImport` | equivalent | `invalid-import-type` |  |
| `LegacySyntax` | none | — |  |
| `LessSpecificClassConstantType` | none | — |  |
| `LessSpecificImplementedReturnType` | equivalent | `incompatible-return-type` |  |
| `LessSpecificReturnStatement` | equivalent | `less-specific-return-statement` |  |
| `LessSpecificReturnType` | equivalent | `overly-wide-return-type` |  |
| `LiteralKeyUnshapedArray` | partial | `possibly-undefined-string-array-index` | with `strict-array-index-existence = true`, for another reason |
| `LoopInvalidation` | none | — |  |
| `MethodSignatureMismatch` | equivalent | `incompatible-parameter-type` |  |
| `MethodSignatureMustOmitReturnType` | equivalent | `semantics` |  |
| `MethodSignatureMustProvideReturnType` | none | — |  |
| `MismatchingDocblockParamType` | equivalent | `docblock-type-mismatch` |  |
| `MismatchingDocblockPropertyType` | equivalent | `docblock-type-mismatch` |  |
| `MismatchingDocblockReturnType` | equivalent | `docblock-type-mismatch` |  |
| `MissingAbstractPureAnnotation` | none | — | purity |
| `MissingClassConstType` | equivalent | `missing-constant-type` |  |
| `MissingClosureParamType` | equivalent | `missing-parameter-type` | needs `check-closure-missing-type-hints = true` |
| `MissingClosureReturnType` | equivalent | `missing-return-type` | needs `check-closure-missing-type-hints = true` |
| `MissingConstructor` | partial | `missing-constructor` | the code exists; the sample is not reported, real code is |
| `MissingDependency` | equivalent | `non-existent-class-like` |  |
| `MissingDocblockType` | equivalent | `invalid-docblock` |  |
| `MissingExtensionRequirement` | none | — | PHP extension requirements |
| `MissingFile` | none | — |  |
| `MissingImmutableAnnotation` | none | — | immutability |
| `MissingInterfaceImmutableAnnotation` | none | — | immutability |
| `MissingOverrideAttribute` | equivalent | `missing-override-attribute` | needs `check-missing-override = true` |
| `MissingParamType` | equivalent | `missing-parameter-type` |  |
| `MissingPropertyType` | equivalent | `missing-property-type` |  |
| `MissingPureAnnotation` | none | — | purity |
| `MissingReturnType` | equivalent | `missing-return-type` |  |
| `MissingTemplateParam` | equivalent | `missing-template-parameter` |  |
| `MissingThrowsDocblock` | equivalent | `unhandled-thrown-type` |  |
| `MixedArgument` | equivalent | `mixed-argument` |  |
| `MixedArgumentTypeCoercion` | equivalent | `less-specific-nested-argument-type` |  |
| `MixedArrayAccess` | equivalent | `mixed-array-access` |  |
| `MixedArrayAssignment` | equivalent | `mixed-array-assignment` |  |
| `MixedArrayOffset` | partial | `mixed-array-index` | the code exists; the sample is not reported, real code is |
| `MixedArrayTypeCoercion` | none | — |  |
| `MixedAssignment` | equivalent | `mixed-assignment` |  |
| `MixedClone` | equivalent | `mixed-clone` |  |
| `MixedFunctionCall` | equivalent | `invalid-callable` |  |
| `MixedMethodCall` | equivalent | `mixed-method-access` |  |
| `MixedOperand` | equivalent | `mixed-operand` |  |
| `MixedPropertyAssignment` | equivalent | `mixed-property-access` |  |
| `MixedPropertyFetch` | equivalent | `mixed-property-access` |  |
| `MixedPropertyTypeCoercion` | equivalent | `mixed-property-type-coercion` |  |
| `MixedReturnStatement` | equivalent | `mixed-return-statement` |  |
| `MixedReturnTypeCoercion` | equivalent | `less-specific-nested-return-statement` |  |
| `MixedStringOffsetAssignment` | none | — |  |
| `MoreSpecificImplementedParamType` | equivalent | `incompatible-parameter-type` |  |
| `MoreSpecificReturnType` | equivalent | `less-specific-return-statement` |  |
| `MutableDependency` | none | — | immutability |
| `NamedArgumentNotAllowed` | equivalent | `named-argument-not-allowed` |  |
| `NoEnumProperties` | equivalent | `semantics` |  |
| `NoInterfaceProperties` | equivalent | `non-existent-property` |  |
| `NoValue` | equivalent | `impossible-assignment` |  |
| `NonInvariantDocblockPropertyType` | equivalent | `incompatible-property-type` |  |
| `NonInvariantPropertyType` | equivalent | `incompatible-property-type` |  |
| `NonStaticSelfCall` | none | — |  |
| `NonVariableReferenceReturn` | equivalent | `invalid-return-statement` |  |
| `NullArgument` | equivalent | `null-argument` |  |
| `NullArrayAccess` | equivalent | `null-array-access` |  |
| `NullArrayOffset` | equivalent | `null-array-index` |  |
| `NullFunctionCall` | equivalent | `invalid-callable` |  |
| `NullIterator` | equivalent | `null-iterator` |  |
| `NullOperand` | equivalent | `null-operand` |  |
| `NullPropertyAssignment` | equivalent | `null-property-access` |  |
| `NullPropertyFetch` | equivalent | `null-property-access` |  |
| `NullReference` | equivalent | `method-access-on-null` |  |
| `NullableReturnStatement` | equivalent | `invalid-return-statement` |  |
| `OverriddenFinalConstant` | equivalent | `override-final-constant` |  |
| `OverriddenFinalProperty` | equivalent | `override-final-property` |  |
| `OverriddenInterfaceConstant` | none | — |  |
| `OverriddenMethodAccess` | equivalent | `incompatible-visibility` |  |
| `OverriddenPropertyAccess` | equivalent | `incompatible-property-access` |  |
| `ParadoxicalCondition` | none | — |  |
| `ParamNameMismatch` | equivalent | `incompatible-parameter-name` |  |
| `ParentNotFound` | equivalent | `invalid-parent-type` |  |
| `ParseError` | equivalent | `parse` |  |
| `PluginIssue` | Psalm-specific | — | Psalm plugin API |
| `PositionalArgumentNotAllowed` | none | — |  |
| `PossibleRawObjectIteration` | equivalent | `non-iterable-object-iteration` |  |
| `PossiblyFalseArgument` | equivalent | `possibly-false-argument` |  |
| `PossiblyFalseIterator` | equivalent | `possibly-false-iterator` |  |
| `PossiblyFalseOperand` | equivalent | `possibly-false-operand` |  |
| `PossiblyFalsePropertyAssignmentValue` | equivalent | `invalid-property-assignment-value` |  |
| `PossiblyFalseReference` | equivalent | `invalid-method-access` |  |
| `PossiblyInvalidArgument` | equivalent | `possibly-invalid-argument` |  |
| `PossiblyInvalidArrayAccess` | equivalent | `possibly-invalid-array-access` |  |
| `PossiblyInvalidArrayAssignment` | equivalent | `possibly-invalid-array-access` |  |
| `PossiblyInvalidArrayOffset` | partial | `undefined-int-array-index` | only the array side of the union is checked |
| `PossiblyInvalidCast` | equivalent | `invalid-type-cast` |  |
| `PossiblyInvalidClone` | equivalent | `possibly-invalid-clone` |  |
| `PossiblyInvalidDocblockTag` | none | — |  |
| `PossiblyInvalidFunctionCall` | equivalent | `invalid-callable` |  |
| `PossiblyInvalidIterator` | equivalent | `possibly-invalid-iterator` |  |
| `PossiblyInvalidMethodCall` | equivalent | `invalid-method-access` |  |
| `PossiblyInvalidOperand` | equivalent | `possibly-invalid-operand` |  |
| `PossiblyInvalidPropertyAssignment` | equivalent | `invalid-property-access` |  |
| `PossiblyInvalidPropertyAssignmentValue` | equivalent | `invalid-property-assignment-value` |  |
| `PossiblyInvalidPropertyFetch` | equivalent | `invalid-property-access` |  |
| `PossiblyNullArgument` | equivalent | `possibly-null-argument` |  |
| `PossiblyNullArrayAccess` | equivalent | `possibly-null-array-access` |  |
| `PossiblyNullArrayAssignment` | partial | `mixed-array-assignment` | reported as an assignment on `mixed` |
| `PossiblyNullArrayOffset` | equivalent | `possibly-null-array-index` |  |
| `PossiblyNullFunctionCall` | equivalent | `invalid-callable` |  |
| `PossiblyNullIterator` | equivalent | `possibly-null-iterator` |  |
| `PossiblyNullOperand` | equivalent | `possibly-null-operand` |  |
| `PossiblyNullPropertyAssignment` | equivalent | `possibly-null-property-access` |  |
| `PossiblyNullPropertyAssignmentValue` | equivalent | `invalid-property-assignment-value` |  |
| `PossiblyNullPropertyFetch` | equivalent | `possibly-null-property-access` |  |
| `PossiblyNullReference` | equivalent | `possible-method-access-on-null` |  |
| `PossiblyUndefinedArrayOffset` | equivalent | `possibly-undefined-string-array-index` |  |
| `PossiblyUndefinedGlobalVariable` | equivalent | `possibly-undefined-variable` |  |
| `PossiblyUndefinedIntArrayOffset` | equivalent | `possibly-undefined-int-array-index` | needs `strict-array-index-existence = true` |
| `PossiblyUndefinedMethod` | equivalent | `non-existent-method` |  |
| `PossiblyUndefinedStringArrayOffset` | equivalent | `possibly-undefined-string-array-index` | needs `strict-array-index-existence = true` |
| `PossiblyUndefinedVariable` | equivalent | `possibly-undefined-variable` |  |
| `PossiblyUnusedMethod` | none | — | unused code |
| `PossiblyUnusedParam` | equivalent | `unused-parameter` |  |
| `PossiblyUnusedProperty` | none | — | unused code |
| `PossiblyUnusedReturnValue` | none | — | unused code |
| `PrivateFinalMethod` | none | — |  |
| `PropertyNotSetInConstructor` | partial | `uninitialized-property` | the code exists; the sample is not reported, real code is |
| `PropertyTypeCoercion` | equivalent | `property-type-coercion` |  |
| `RawObjectIteration` | equivalent | `non-iterable-object-iteration` |  |
| `RedundantCast` | equivalent | `redundant-cast` |  |
| `RedundantCastGivenDocblockType` | equivalent | `redundant-cast` |  |
| `RedundantCondition` | equivalent | `redundant-condition` |  |
| `RedundantConditionGivenDocblockType` | equivalent | `redundant-condition-given-docblock-type` |  |
| `RedundantFlag` | none | — |  |
| `RedundantFunctionCall` | none | — |  |
| `RedundantFunctionCallGivenDocblockType` | none | — |  |
| `RedundantIdentityWithTrue` | equivalent | `redundant-comparison` | needs `no-boolean-literal-comparison = true` |
| `RedundantNullsafeOperator` | equivalent | linter `no-redundant-nullsafe` |  |
| `RedundantPropertyInitializationCheck` | none | — |  |
| `ReferenceConstraintViolation` | equivalent | `reference-constraint-violation` |  |
| `ReferenceReusedFromConfusingScope` | equivalent | `reference-reused-from-confusing-scope` |  |
| `ReservedWord` | equivalent | `non-existent-class-like` |  |
| `RiskyCast` | equivalent | `array-to-int-cast` |  |
| `RiskyTruthyFalsyComparison` | none | — |  |
| `StringIncrement` | none | — |  |
| `TaintedCallable` | none | — | taint analysis |
| `TaintedCookie` | none | — | taint analysis |
| `TaintedCustom` | none | — | taint analysis |
| `TaintedEval` | partial | linter `no-eval` | flags every `eval`, tainted or not |
| `TaintedExtract` | none | — | taint analysis |
| `TaintedFile` | none | — | taint analysis |
| `TaintedHardcodedSecret` | none | — | taint analysis |
| `TaintedHeader` | none | — | taint analysis |
| `TaintedHtml` | partial | linter `tainted-data-to-sink` | a superglobal passed straight to `echo`/`print` only; the sample is not reported |
| `TaintedHtmlAttribute` | none | — | taint analysis |
| `TaintedInclude` | none | — | taint analysis |
| `TaintedInput` | Psalm-specific | — | parent of the `Tainted*` issues |
| `TaintedLdap` | none | — | taint analysis |
| `TaintedLlmPrompt` | none | — | taint analysis |
| `TaintedNosql` | none | — | taint analysis |
| `TaintedPii` | none | — | taint analysis |
| `TaintedRedirect` | none | — | taint analysis |
| `TaintedSSRF` | none | — | taint analysis |
| `TaintedShell` | none | — | taint analysis |
| `TaintedSleep` | none | — | taint analysis |
| `TaintedSql` | none | — | taint analysis |
| `TaintedStackTrace` | partial | linter `sensitive-parameter` | asks for `#[SensitiveParameter]`, does not follow the data |
| `TaintedSystemSecret` | none | — | taint analysis |
| `TaintedTextWithQuotes` | none | — | taint analysis |
| `TaintedTimingComparison` | none | — | taint analysis |
| `TaintedUnserialize` | none | — | taint analysis |
| `TaintedUrlComponent` | none | — | taint analysis |
| `TaintedUrlPath` | none | — | taint analysis |
| `TaintedUrlScheme` | none | — | taint analysis |
| `TaintedUserSecret` | none | — | taint analysis |
| `TaintedXpath` | none | — | taint analysis |
| `TooFewArguments` | equivalent | `too-few-arguments` |  |
| `TooManyArguments` | equivalent | `too-many-arguments` |  |
| `TooManyTemplateParams` | equivalent | `excess-template-parameter` |  |
| `Trace` | partial | `psalm-trace` | the code exists; `@psalm-trace` is reported as `invalid-docblock` |
| `TraitMethodSignatureMismatch` | equivalent | `incompatible-parameter-type` |  |
| `TypeDoesNotContainNull` | equivalent | `impossible-condition` |  |
| `TypeDoesNotContainType` | equivalent | `impossible-condition` |  |
| `UncaughtThrowInGlobalScope` | none | — |  |
| `UndefinedAttributeClass` | equivalent | `non-existent-attribute-class` |  |
| `UndefinedClass` | equivalent | `non-existent-class` |  |
| `UndefinedConstant` | equivalent | `non-existent-constant` |  |
| `UndefinedDocblockClass` | equivalent | `non-existent-class-like` |  |
| `UndefinedFunction` | equivalent | `non-existent-function` |  |
| `UndefinedGlobalVariable` | equivalent | `undefined-variable` |  |
| `UndefinedInterface` | equivalent | `invalid-extend` |  |
| `UndefinedInterfaceMethod` | equivalent | `non-existent-method` |  |
| `UndefinedMagicMethod` | equivalent | `non-documented-method` |  |
| `UndefinedMagicPropertyAssignment` | equivalent | `non-documented-property` |  |
| `UndefinedMagicPropertyFetch` | equivalent | `non-documented-property` |  |
| `UndefinedMethod` | equivalent | `non-existent-method` |  |
| `UndefinedPropertyAssignment` | equivalent | `non-existent-property` |  |
| `UndefinedPropertyFetch` | equivalent | `non-existent-property` |  |
| `UndefinedThisPropertyAssignment` | equivalent | `non-existent-property` |  |
| `UndefinedThisPropertyFetch` | equivalent | `non-existent-property` |  |
| `UndefinedTrace` | partial | `invalid-docblock` | reported as an invalid docblock |
| `UndefinedTrait` | equivalent | `non-existent-class-like` |  |
| `UndefinedVariable` | equivalent | `undefined-variable` |  |
| `UnevaluatedCode` | equivalent | `unevaluated-code` |  |
| `UnhandledMatchCondition` | equivalent | `match-not-exhaustive` |  |
| `UnimplementedAbstractMethod` | equivalent | `unimplemented-abstract-method` |  |
| `UnimplementedInterfaceMethod` | equivalent | `unimplemented-abstract-method` |  |
| `UninitializedProperty` | partial | `uninitialized-property` | the code exists; the sample is not reported |
| `UnnecessaryVarAnnotation` | equivalent | `redundant-docblock-type` |  |
| `UnrecognizedExpression` | Psalm-specific | — | Psalm internal |
| `UnrecognizedStatement` | Psalm-specific | — | Psalm internal |
| `UnresolvableConstant` | equivalent | `non-existent-class-constant` |  |
| `UnresolvableInclude` | none | — |  |
| `UnsafeGenericInstantiation` | none | — |  |
| `UnsafeInstantiation` | equivalent | `unsafe-instantiation` |  |
| `UnsupportedPropertyReferenceUsage` | none | — |  |
| `UnsupportedReferenceUsage` | none | — |  |
| `UnusedBaselineEntry` | Psalm-specific | — | Psalm baseline |
| `UnusedClass` | none | — | unused code |
| `UnusedClosureParam` | equivalent | `unused-parameter` |  |
| `UnusedConstructor` | none | — | unused code |
| `UnusedDocblockParam` | equivalent | `invalid-param-tag` |  |
| `UnusedForeachValue` | none | — | unused code |
| `UnusedFunctionCall` | equivalent | `unused-statement` |  |
| `UnusedIssueHandlerSuppression` | Psalm-specific | — | Psalm configuration |
| `UnusedMethod` | equivalent | `unused-method` |  |
| `UnusedMethodCall` | partial | `unused-method-call` | the code exists; the sample is not reported |
| `UnusedParam` | equivalent | `unused-parameter` |  |
| `UnusedProperty` | equivalent | `unused-property` |  |
| `UnusedPsalmSuppress` | Psalm-specific | — | `@psalm-suppress` |
| `UnusedReturnValue` | partial | linter `no-unused-return-value` | flags the call that drops a value, not the function whose value nobody reads |
| `UnusedVariable` | none | — | unused code; lint `no-dead-store` follows linear flow only |
| `WeakCipher` | none | — | security heuristic |
| `WeakHash` | none | — | security heuristic |
| `WeakRandom` | none | — | security heuristic |
| `WrongCaseFunction` | equivalent | `incorrect-function-casing` |  |
| `XmlExternalEntity` | none | — | security heuristic |
