<?php

declare(strict_types=1);

namespace MagoMigrate\Phpstan;

use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * PHPStan error identifier → `mago analyze` issue codes, by PHPStan level.
 *
 * A PHPStan rule is registered at a level (`#[RegisteredRule(level)]` in PHPStan's source), and
 * the parameters a level turns on widen what some rules report under the same identifier:
 * `argument.type` is a plain type error from level 5, a partially wrong union from level 7
 * (checkUnionTypes), a nullable value from level 8 (checkNullables), mixed from level 9
 * (checkExplicitMixed). Mago tells those cases apart by issue code, so an identifier maps to
 * the codes of every level up to the configured one.
 *
 * Mago's analyzer descends from Psalm and Hakana, not PHPStan: same concerns, other codes, other
 * line choices. A status of Equivalent is a claim the parity fixtures check
 * (tests/Fixtures/phpstan-levels); the table is curated, not every PHPStan identifier: an
 * identifier it lacks is reported as missing when `parity phpstan` meets it.
 */
final class LevelMapping
{
    /** PHPStan 2's `max`. */
    public const int MAX = 10;

    /** Mago's codes for a condition known from PHPDoc types only: PHPStan reports those cases only when treatPhpDocTypesAsCertain is on. */
    private const array PHPDOC_CODES = ['redundant-condition-given-docblock-type', 'docblock-type-contradiction'];

    private const string MIXED_AT_9 = 'At level 9 PHPStan reports explicitly declared `mixed` only (checkExplicitMixed); Mago\'s `mixed-*` codes report any mixed value, as PHPStan does from level 10.';

    private const string UNIONS = 'Mago reports one issue per member of a union it cannot resolve, PHPStan one per expression.';

    /**
     * @var array<string, array{level: int, codes: array<int, list<string>>, status: Status, notes?: list<string>, approximateBelow?: array{int, string}, docblock?: bool, when?: string, settings?: array<string, bool>}>
     *            identifier or pattern (`*`, `{a,b}`), never wider than PHPStan's own identifiers: phpstan/* extensions reuse the prefixes => the level its rule reports from, Mago's codes by the level they join at
     */
    private const array RULES = [
        // Level 0: unknown symbols, wrong argument counts, always undefined variables.
        'class.notFound' => ['level' => 0, 'codes' => [0 => ['non-existent-class', 'non-existent-class-like', 'non-existent-attribute-class', 'non-existent-catch-type', 'non-existent-method']], 'status' => Status::Approximate, 'notes' => ['Mago reports a static call on an unknown class as a method that does not exist, `non-existent-method`, which other identifiers share.', 'PHPStan reports every call to a method of an unknown class, and an unknown class in a PHPDoc return type; Mago reports neither.']],
        'interface.notFound' => ['level' => 0, 'codes' => [0 => ['non-existent-class-like']], 'status' => Status::Approximate, 'notes' => ['Mago reports unknown interfaces with every other unknown class-like.']],
        'trait.notFound' => ['level' => 0, 'codes' => [0 => ['non-existent-class-like']], 'status' => Status::Approximate, 'notes' => ['Mago reports unknown traits with every other unknown class-like.']],
        'function.notFound' => ['level' => 0, 'codes' => [0 => ['non-existent-function']], 'status' => Status::Equivalent],
        'classConstant.notFound' => ['level' => 0, 'codes' => [0 => ['non-existent-class-constant']], 'status' => Status::Equivalent],
        'variable.undefined' => ['level' => 0, 'codes' => [0 => ['undefined-variable'], 1 => ['possibly-undefined-variable']], 'status' => Status::Equivalent, 'notes' => ['PHPStan reports a variable that might not be defined (checkMaybeUndefinedVariables, level 1) under the same identifier.']],
        'arguments.count' => ['level' => 0, 'codes' => [0 => ['too-few-arguments'], 1 => ['too-many-arguments']], 'status' => Status::Equivalent, 'notes' => ['PHPStan reports extra arguments from level 1 (checkExtraArguments).']],
        'argument.unknown' => ['level' => 0, 'codes' => [0 => ['invalid-named-argument']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'argument.duplicate' => ['level' => 0, 'codes' => [0 => ['duplicate-named-argument']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'new.abstract' => ['level' => 0, 'codes' => [0 => ['abstract-instantiation']], 'status' => Status::Equivalent],
        'new.interface' => ['level' => 0, 'codes' => [0 => ['interface-instantiation']], 'status' => Status::Equivalent],
        'new.trait' => ['level' => 0, 'codes' => [0 => ['trait-instantiation']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'new.enum' => ['level' => 0, 'codes' => [0 => ['enum-instantiation']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'method.notFound' => ['level' => 0, 'codes' => [0 => ['non-existent-method'], 7 => ['possibly-non-existent-method']], 'status' => Status::Approximate, 'approximateBelow' => [2, 'Below level 2 PHPStan checks only calls on `$this`; Mago checks every expression.'], 'notes' => [self::UNIONS, 'On a union with a non-object member, PHPStan reports only `method.nonObject`; Mago also reports the members lacking the method.']],
        'staticMethod.notFound' => ['level' => 0, 'codes' => [0 => ['non-existent-method']], 'status' => Status::Equivalent, 'notes' => ['Mago reports it as `non-existent-method`, as it does instance methods.']],
        'property.notFound' => ['level' => 0, 'codes' => [0 => ['non-existent-property'], 7 => ['possibly-non-existent-property']], 'status' => Status::Equivalent, 'approximateBelow' => [2, 'Below level 2 PHPStan checks only calls on `$this`; Mago checks every expression.']],
        'staticProperty.notFound' => ['level' => 0, 'codes' => [0 => ['non-existent-property']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'return.missing' => ['level' => 0, 'codes' => [0 => ['missing-return-statement']], 'status' => Status::Approximate, 'notes' => ['PHPStan reports the function\'s closing brace, Mago its return type.']],
        'array.duplicateKey' => ['level' => 0, 'codes' => [0 => ['duplicate-array-key']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'break.outOfLoop' => ['level' => 0, 'codes' => [0 => ['invalid-break']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'continue.outOfLoop' => ['level' => 0, 'codes' => [0 => ['invalid-continue']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'class.extendsFinal' => ['level' => 0, 'codes' => [0 => ['extend-final-class']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'method.parentMethodFinal' => ['level' => 0, 'codes' => [0 => ['override-final-method']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'method.visibility' => ['level' => 0, 'codes' => [0 => ['incompatible-visibility']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'method.childParameterType' => ['level' => 0, 'codes' => [0 => ['incompatible-parameter-type']], 'status' => Status::Approximate, 'notes' => ['Mago compares PHPDoc parameter types too.']],
        'method.childReturnType' => ['level' => 0, 'codes' => [0 => ['incompatible-return-type']], 'status' => Status::Approximate, 'notes' => ['Mago compares PHPDoc return types too.']],
        'method.abstract' => ['level' => 0, 'codes' => [0 => ['unimplemented-abstract-method']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'catch.notThrowable' => ['level' => 0, 'codes' => [0 => ['catch-type-not-throwable']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'property.missingNativeType' => ['level' => 0, 'codes' => [0 => ['incompatible-property-type']], 'status' => Status::Approximate, 'notes' => ['Mago compares PHPDoc property types too.']],

        // Level 1: possibly undefined variables, unused closure uses, isset/empty/?? on what is never null.
        'constant.notFound' => ['level' => 1, 'codes' => [1 => ['non-existent-constant']], 'status' => Status::Equivalent],
        'isset.{variable,offset,property,expr,initializedProperty}' => ['level' => 1, 'codes' => [1 => ['redundant-isset-check', 'impossible-key-check']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'nullCoalesce.{variable,offset,property,expr,initializedProperty}' => ['level' => 1, 'codes' => [1 => ['redundant-null-coalesce']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'empty.{variable,offset,property,expr,initializedProperty}' => ['level' => 1, 'codes' => [1 => ['redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'notes' => ['Mago has no code of its own for `empty()`.']],

        // Level 2: unknown methods and properties on every expression, PHPDoc, operators, casts, echo.
        'method.nonObject' => ['level' => 2, 'codes' => [2 => ['invalid-method-access', 'method-access-on-null'], 7 => ['ambiguous-object-method-access'], 8 => ['possible-method-access-on-null'], 9 => ['mixed-method-access']], 'status' => Status::Equivalent],
        'property.nonObject' => ['level' => 2, 'codes' => [2 => ['invalid-property-access', 'null-property-access'], 7 => ['ambiguous-object-property-access'], 8 => ['possibly-null-property-access'], 9 => ['mixed-property-access']], 'status' => Status::Equivalent],
        'binaryOp.invalid' => ['level' => 2, 'codes' => [2 => ['invalid-operand', 'null-operand', 'false-operand', 'array-to-string-conversion'], 7 => ['possibly-invalid-operand', 'possibly-false-operand'], 8 => ['possibly-null-operand'], 9 => ['mixed-operand']], 'status' => Status::Approximate, 'notes' => ['PHPStan reports the left operand\'s line, Mago the operand at fault.']],
        'assignOp.invalid' => ['level' => 2, 'codes' => [2 => ['invalid-operand', 'null-operand', 'false-operand'], 7 => ['possibly-invalid-operand', 'possibly-false-operand'], 8 => ['possibly-null-operand'], 9 => ['mixed-operand']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'cast.{int,string,double,bool}' => ['level' => 2, 'codes' => [2 => ['invalid-type-cast', 'array-to-int-cast', 'implicit-resource-to-string-cast']], 'status' => Status::Approximate, 'notes' => ['Mago reports no cast of a mixed value to int or string, which PHPStan reports from level 9.']],
        'echo.nonString' => ['level' => 2, 'codes' => [2 => ['array-to-string-conversion'], 5 => ['invalid-argument'], 9 => ['mixed-argument']], 'status' => Status::Approximate, 'notes' => ['Mago reports `echo` arguments with every other argument, under codes argument.type turns on from level 5: below it, Mago reports only arrays echoed.']],
        'generics.notGeneric' => ['level' => 2, 'codes' => [2 => ['excess-template-parameter']], 'status' => Status::Approximate, 'notes' => ['Mago reports template arguments given to a non-generic class only where it reads the type.']],
        'generics.lessTypes' => ['level' => 2, 'codes' => [2 => ['missing-template-parameter']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'generics.notSubtype' => ['level' => 2, 'codes' => [2 => ['invalid-template-parameter', 'template-constraint-violation']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'parameter.defaultValue' => ['level' => 2, 'codes' => [2 => ['invalid-parameter-default-value']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'phpDoc.parseError' => ['level' => 2, 'codes' => [2 => ['invalid-docblock']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'return.phpDocType' => ['level' => 2, 'codes' => [2 => ['docblock-type-mismatch']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'parameter.phpDocType' => ['level' => 2, 'codes' => [2 => ['docblock-type-mismatch']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'property.phpDocType' => ['level' => 2, 'codes' => [2 => ['docblock-type-mismatch']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],

        // Level 3: return types, types assigned to properties, offsets, iterables.
        'return.type' => ['level' => 3, 'codes' => [3 => ['invalid-return-statement', 'less-specific-return-statement', 'less-specific-nested-return-statement'], 7 => ['falsable-return-statement'], 8 => ['nullable-return-statement'], 9 => ['mixed-return-statement']], 'status' => Status::Equivalent, 'approximateBelow' => [7, 'Mago reports a value partially wrong, such as `array<Invoice|string>` for `array<Invoice>`, under its plain code: PHPStan reports it from level 7 (checkUnionTypes).']],
        'return.void' => ['level' => 3, 'codes' => [3 => ['invalid-return-statement']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'return.empty' => ['level' => 3, 'codes' => [3 => ['invalid-return-statement']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'assign.propertyType' => ['level' => 3, 'codes' => [3 => ['invalid-property-assignment-value', 'property-type-coercion'], 9 => ['mixed-property-type-coercion']], 'status' => Status::Equivalent],
        'property.defaultValue' => ['level' => 3, 'codes' => [3 => ['invalid-property-default-value']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'offsetAccess.notFound' => ['level' => 3, 'codes' => [3 => ['undefined-int-array-index', 'undefined-string-array-index'], 7 => ['possibly-undefined-int-array-index', 'possibly-undefined-string-array-index']], 'status' => Status::Approximate, 'notes' => ['Mago reports a key that might be missing from a declared array shape, but not from a shape PHPStan infers from the code that builds the array, which Mago infers as a general array.']],
        'offsetAccess.nonOffsetAccessible' => ['level' => 3, 'codes' => [3 => ['invalid-array-access', 'null-array-access', 'false-array-access', 'impossible-array-access'], 7 => ['possibly-invalid-array-access', 'possibly-false-array-access'], 8 => ['possibly-null-array-access'], 9 => ['mixed-array-access', 'mixed-array-assignment']], 'status' => Status::Approximate, 'notes' => ['Mago reports a mixed array once per access in a chain, PHPStan once per expression.']],
        'offsetAccess.invalidOffset' => ['level' => 3, 'codes' => [3 => ['invalid-array-index', 'mismatched-array-index'], 8 => ['possibly-null-array-index'], 9 => ['mixed-array-index']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'foreach.nonIterable' => ['level' => 3, 'codes' => [3 => ['invalid-iterator', 'null-iterator', 'false-iterator', 'non-iterable-object-iteration'], 7 => ['possibly-invalid-iterator', 'possibly-false-iterator'], 8 => ['possibly-null-iterator']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'clone.nonObject' => ['level' => 3, 'codes' => [3 => ['invalid-clone'], 7 => ['possibly-invalid-clone'], 9 => ['mixed-clone']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'generator.valueType' => ['level' => 3, 'codes' => [3 => ['invalid-yield-value-type']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'generator.keyType' => ['level' => 3, 'codes' => [3 => ['invalid-yield-key-type']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],

        // Level 4: dead code, always true or false conditions, unused private members, results unused.
        'deadCode.unreachable' => ['level' => 4, 'codes' => [4 => ['unevaluated-code']], 'status' => Status::Approximate, 'notes' => ['Mago does not report the statements after a branch whose condition it already knows, which PHPStan reports as unreachable.']],
        'instanceof.alwaysTrue' => ['level' => 4, 'codes' => [4 => ['redundant-type-comparison', 'redundant-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'instanceof.alwaysFalse' => ['level' => 4, 'codes' => [4 => ['impossible-type-comparison', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'function.alreadyNarrowedType' => ['level' => 4, 'codes' => [4 => ['redundant-type-comparison', 'redundant-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Mago reports the type check and the condition it makes: two issues for one PHPStan error.']],
        'function.impossibleType' => ['level' => 4, 'codes' => [4 => ['impossible-type-comparison', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'method.alreadyNarrowedType' => ['level' => 4, 'codes' => [4 => ['redundant-type-comparison', 'redundant-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'method.impossibleType' => ['level' => 4, 'codes' => [4 => ['impossible-type-comparison', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'staticMethod.alreadyNarrowedType' => ['level' => 4, 'codes' => [4 => ['redundant-type-comparison', 'redundant-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'staticMethod.impossibleType' => ['level' => 4, 'codes' => [4 => ['impossible-type-comparison', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'identical.always*' => ['level' => 4, 'codes' => [4 => ['redundant-comparison', 'redundant-condition', 'impossible-condition']], 'status' => Status::Equivalent, 'docblock' => true],
        'notIdentical.always*' => ['level' => 4, 'codes' => [4 => ['redundant-comparison', 'redundant-condition', 'impossible-condition']], 'status' => Status::Equivalent, 'docblock' => true],
        'equal.always*' => ['level' => 4, 'codes' => [4 => ['redundant-comparison', 'redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'notEqual.always*' => ['level' => 4, 'codes' => [4 => ['redundant-comparison', 'redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'if.always*' => ['level' => 4, 'codes' => [4 => ['redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'elseif.always*' => ['level' => 4, 'codes' => [4 => ['redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'ternary.always*' => ['level' => 4, 'codes' => [4 => ['redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'while.always*' => ['level' => 4, 'codes' => [4 => ['redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'booleanAnd.*lways*' => ['level' => 4, 'codes' => [4 => ['redundant-logical-operation', 'redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'booleanOr.*lways*' => ['level' => 4, 'codes' => [4 => ['redundant-logical-operation', 'redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'booleanNot.always*' => ['level' => 4, 'codes' => [4 => ['redundant-condition', 'impossible-condition']], 'status' => Status::Approximate, 'docblock' => true, 'notes' => ['Not covered by the fixtures.']],
        'match.alwaysTrue' => ['level' => 4, 'codes' => [4 => ['match-arm-always-true']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'match.alwaysFalse' => ['level' => 4, 'codes' => [4 => ['unreachable-match-arm']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'match.unhandled' => ['level' => 4, 'codes' => [4 => ['match-not-exhaustive']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'nullsafe.neverNull' => ['level' => 4, 'codes' => [4 => ['redundant-nullsafe-operator']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'catch.neverThrown' => ['level' => 4, 'codes' => [4 => ['dead-catch']], 'status' => Status::Approximate, 'settings' => ['check-dead-catch' => true], 'notes' => ['Not covered by the fixtures.']],
        'property.unused' => ['level' => 4, 'codes' => [4 => ['unused-property']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'property.onlyWritten' => ['level' => 4, 'codes' => [4 => ['write-only-property']], 'status' => Status::Equivalent],
        'method.unused' => ['level' => 4, 'codes' => [4 => ['unused-method']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'function.resultUnused' => ['level' => 4, 'codes' => [4 => ['unused-statement', 'unused-function-call']], 'status' => Status::Equivalent],
        'method.resultUnused' => ['level' => 4, 'codes' => [4 => ['unused-method-call']], 'status' => Status::Approximate, 'notes' => ['Mago reports an unused method call only when it knows the method has no side effect: PHPStan assumes it from the method\'s return type.']],
        'staticMethod.resultUnused' => ['level' => 4, 'codes' => [4 => ['unused-method-call']], 'status' => Status::Approximate, 'notes' => ['Mago reports an unused method call only when it knows the method has no side effect.']],
        'expr.resultUnused' => ['level' => 4, 'codes' => [4 => ['unused-statement']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],
        'return.unusedType' => ['level' => 4, 'codes' => [4 => ['overly-wide-return-type']], 'status' => Status::Approximate, 'settings' => ['find-overly-wide-return-types' => true], 'notes' => ['PHPStan checks private and final methods only (checkTooWideReturnTypesInProtectedAndPublicMethods off); Mago checks every function.']],

        // Level 5: argument types.
        'argument.type' => ['level' => 5, 'codes' => [5 => ['invalid-argument', 'null-argument', 'false-argument', 'less-specific-argument', 'less-specific-nested-argument-type'], 7 => ['possibly-invalid-argument', 'possibly-false-argument'], 8 => ['possibly-null-argument'], 9 => ['mixed-argument']], 'status' => Status::Equivalent, 'approximateBelow' => [7, 'Mago reports a value partially wrong, such as `array<Invoice|string>` for `array<Invoice>`, under its plain code: PHPStan reports it from level 7 (checkUnionTypes).']],
        'argument.byRef' => ['level' => 5, 'codes' => [5 => ['invalid-pass-by-reference']], 'status' => Status::Approximate, 'notes' => ['Not covered by the fixtures.']],

        // Level 6: missing type hints.
        'missingType.parameter' => ['level' => 6, 'codes' => [6 => ['missing-parameter-type']], 'status' => Status::Equivalent, 'settings' => ['check-missing-type-hints' => true]],
        'missingType.return' => ['level' => 6, 'codes' => [6 => ['missing-return-type']], 'status' => Status::Equivalent, 'settings' => ['check-missing-type-hints' => true]],
        'missingType.property' => ['level' => 6, 'codes' => [6 => ['missing-property-type']], 'status' => Status::Equivalent, 'settings' => ['check-missing-type-hints' => true]],
        'missingType.iterableValue' => ['level' => 6, 'codes' => [6 => ['imprecise-type']], 'status' => Status::Approximate, 'settings' => ['check-missing-type-hints' => true], 'notes' => ['Mago reports a plain array or iterable, not a list, a Traversable or a generic class without its value type.']],
        'missingType.generics' => ['level' => 6, 'codes' => [6 => ['missing-template-parameter']], 'status' => Status::Approximate, 'notes' => ['Mago reports a generic class used without its template arguments only where it resolves the type.']],

        // Off by default in every level: turned on by a parameter.
        'property.uninitialized' => ['level' => 0, 'codes' => [0 => ['uninitialized-property', 'missing-constructor']], 'status' => Status::Approximate, 'when' => 'checkUninitializedProperties', 'settings' => ['check-property-initialization' => true], 'notes' => ['Not covered by the fixtures.']],
        'missingType.checkedException' => ['level' => 0, 'codes' => [0 => ['unhandled-thrown-type']], 'status' => Status::Approximate, 'when' => 'missingCheckedExceptionInThrows', 'settings' => ['check-throws' => true], 'notes' => ['PHPStan reads checked exceptions from exceptions.checkedExceptionClasses; Mago treats every exception as checked unless listed in unchecked-exceptions.']],
        'method.missingOverride' => ['level' => 0, 'codes' => [0 => ['missing-override-attribute']], 'status' => Status::Approximate, 'when' => 'checkMissingOverrideMethodAttribute', 'settings' => ['check-missing-override' => true], 'notes' => ['Not covered by the fixtures.']],
    ];

    /** @var array<string, array{int, string}> PHPStan identifiers with no Mago check: the level they report from, why */
    private const array MISSING = [
        'closure.unusedUse' => [1, 'Mago has no check for it.'],
        'constructor.unusedParameter' => [1, 'Mago\'s `unused-parameter` (find-unused-parameters) checks every function and method, not only constructors: turn it on if you want that.'],
        'new.resultUnused' => [4, 'Mago does not report an object created and thrown away.'],
        'classConstant.unused' => [4, 'Mago has no check for it.'],
        'property.unusedType' => [4, 'Mago does not report a property type wider than every value assigned to it.'],
        'argument.templateType' => [5, 'Mago has no check for it.'],
        'missingType.callable' => [6, 'Mago does not require a callable\'s signature.'],
    ];


    /**
     * @param array<string, bool> $parameters PHPStan's boolean parameters, by name
     *
     * @return list<Translation> the identifiers PHPStan reports at this level, with their Mago codes
     */
    public function translations(int $level, array $parameters = [], bool $phpDocCertain = true): array
    {
        $translations = [];
        foreach (self::RULES as $identifier => $rule) {
            if (!$this->applies($rule, $level, $parameters)) {
                continue;
            }

            $status = $rule['status'];
            $notes = $rule['notes'] ?? [];
            $codes = $this->codesOf($rule, $level, $phpDocCertain);
            if (isset($rule['approximateBelow']) && $level < $rule['approximateBelow'][0]) {
                $status = Status::Approximate;
                $notes[] = $rule['approximateBelow'][1];
            }
            if (9 === $level && [] !== array_filter($codes, static fn (string $code): bool => str_starts_with($code, 'mixed-'))) {
                $status = Status::Approximate;
                $notes[] = self::MIXED_AT_9;
            }

            $translations[] = new Translation($identifier, $status, analyzerCodes: $codes, analyzerSettings: $rule['settings'] ?? [], notes: array_values(array_unique($notes)));
        }

        foreach (self::MISSING as $identifier => [$from, $note]) {
            if ($from <= $level) {
                $translations[] = Translation::missing($identifier, $note);
            }
        }

        return $translations;
    }

    /**
     * @param array<string, bool> $parameters
     *
     * @return list<string> the Mago codes of the identifier at this level; none when the table lacks it or the level does not report it
     */
    public function codesFor(string $identifier, int $level, array $parameters = [], bool $phpDocCertain = true): array
    {
        $rule = self::RULES[$identifier] ?? null;
        if (null === $rule) {
            foreach (self::RULES as $pattern => $candidate) {
                if (self::matches($pattern, $identifier)) {
                    $rule = $candidate;

                    break;
                }
            }
        }

        return null !== $rule && $this->applies($rule, $level, $parameters) ? $this->codesOf($rule, $level, $phpDocCertain) : [];
    }

    /**
     * @param string $pattern a table key: an identifier, or a pattern with `*` and `{a,b}`
     */
    public static function matches(string $pattern, string $identifier): bool
    {
        $regex = preg_replace_callback('/\\\{([^}]+)\\\}/', static fn (array $group): string => '('.str_replace(',', '|', $group[1]).')', str_replace('\\*', '.*', preg_quote($pattern, '/')));

        return 1 === preg_match('/^'.$regex.'$/', $identifier);
    }

    /**
     * @param array{level: int, when?: string} $rule
     * @param array<string, bool>              $parameters
     */
    private function applies(array $rule, int $level, array $parameters): bool
    {
        return $rule['level'] <= $level && (!isset($rule['when']) || ($parameters[$rule['when']] ?? false));
    }

    /**
     * @param array{codes: array<int, list<string>>, docblock?: bool} $rule
     *
     * @return list<string>
     */
    private function codesOf(array $rule, int $level, bool $phpDocCertain): array
    {
        $codes = [];
        foreach ($rule['codes'] as $from => $added) {
            if ($from <= $level) {
                $codes = [...$codes, ...$added];
            }
        }
        if ($phpDocCertain && ($rule['docblock'] ?? false)) {
            $codes = [...$codes, ...self::PHPDOC_CODES];
        }

        return array_values(array_unique($codes));
    }
}
