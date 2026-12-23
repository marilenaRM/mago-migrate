<?php

declare(strict_types=1);

namespace MagoMigrate\Phpcs;

use MagoMigrate\CsFixer\CsFixerMapping;
use MagoMigrate\CsFixer\Rules;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * PHP_CodeSniffer sniff → `mago fmt` settings, or the `mago lint` rules reporting the same code.
 *
 * A status of Equivalent is a claim the tests check on tests/Fixtures/phpcs/samples.php: for the
 * formatter, the sniff reports the sample and has nothing left to report once Mago formatted it;
 * for a lint rule, Mago reports the lines the sniff reports.
 */
final class PhpcsMapping
{
    /** The standards whose sniffs this class knows; any other sniff is a custom one. */
    public const array STANDARDS = ['Generic', 'PEAR', 'PSR1', 'PSR2', 'PSR12', 'SlevomatCodingStandard', 'Squiz', 'Zend'];

    private const array ENABLED = ['enabled' => true, 'level' => 'Error'];

    private const string SLEVOMAT = 'SlevomatCodingStandard.';

    /** Sniffs whose work Mago's formatter always does. */
    private const array FORMATTED = [
        'Generic.Files.LineEndings',
        'Generic.Formatting.DisallowMultipleStatements',
        'Generic.Functions.FunctionCallArgumentSpacing',
        'Generic.PHP.LowerCaseType',
        'Generic.WhiteSpace.HereNowdocIdentifierSpacing',
        'Generic.WhiteSpace.IncrementDecrementSpacing',
        'Generic.WhiteSpace.LanguageConstructSpacing',
        'PEAR.Formatting.MultiLineAssignment',
        'PEAR.WhiteSpace.ObjectOperatorIndent',
        'PSR12.Classes.ClassInstantiation',
        'PSR12.Classes.OpeningBraceSpace',
        'PSR12.Files.OpenTag',
        'PSR12.Functions.NullableTypeDeclaration',
        'PSR12.Functions.ReturnTypeDeclaration',
        'PSR2.Classes.ClassDeclaration',
        'PSR2.Files.EndFileNewline',
        'PSR2.Methods.FunctionClosingBrace',
        'PSR2.Namespaces.NamespaceDeclaration',
        'Generic.Files.EndFileNewline',
        'Squiz.Arrays.ArrayBracketSpacing',
        'Squiz.Classes.LowercaseClassKeywords',
        'Squiz.ControlStructures.ControlSignature',
        'Squiz.ControlStructures.ForEachLoopDeclaration',
        'Squiz.ControlStructures.ForLoopDeclaration',
        'Squiz.ControlStructures.LowercaseDeclaration',
        'Squiz.Functions.FunctionDeclaration',
        'Squiz.Functions.FunctionDeclarationArgumentSpacing',
        'Squiz.Functions.LowercaseFunctionKeywords',
        'Squiz.Strings.EchoedStrings',
        'Squiz.WhiteSpace.FunctionOpeningBraceSpace',
        'Squiz.WhiteSpace.LogicalOperatorSpacing',
        'Squiz.WhiteSpace.ObjectOperatorSpacing',
        'Squiz.WhiteSpace.ScopeKeywordSpacing',
        'Squiz.WhiteSpace.SemicolonSpacing',
        self::SLEVOMAT.'Arrays.ArrayAccess',
        self::SLEVOMAT.'Arrays.MultiLineArrayEndBracketPlacement',
        self::SLEVOMAT.'Arrays.SingleLineArrayWhitespace',
        self::SLEVOMAT.'Attributes.DisallowMultipleAttributesPerLine',
        self::SLEVOMAT.'Classes.BackedEnumTypeSpacing',
        self::SLEVOMAT.'Classes.ClassKeywordOrder',
        self::SLEVOMAT.'Classes.ClassMemberSpacing',
        self::SLEVOMAT.'Classes.MethodSpacing',
        self::SLEVOMAT.'Classes.PropertyDeclaration',
        self::SLEVOMAT.'ControlStructures.DisallowTrailingMultiLineTernaryOperator',
        self::SLEVOMAT.'Functions.NamedArgumentSpacing',
        self::SLEVOMAT.'Operators.NegationOperatorSpacing',
        self::SLEVOMAT.'Operators.SpreadOperatorSpacing',
        self::SLEVOMAT.'PHP.ReferenceSpacing',
        self::SLEVOMAT.'TypeHints.ParameterTypeHintSpacing',
        self::SLEVOMAT.'TypeHints.ReturnTypeHintSpacing',
    ];

    /** Sniffs the formatter takes over with a difference. */
    private const array NEARLY_FORMATTED = [
        self::SLEVOMAT.'Attributes.AttributeAndTargetSpacing' => 'Mago keeps the attribute of a parameter on its line, with a space.',
        'PSR12.Classes.ClosingBrace' => 'Mago keeps a comment on the line of the closing brace.',
        'Generic.PHP.LowerCaseKeyword' => 'Mago keeps the case of `AND`, `OR` and `XOR`.',
        'PSR12.Classes.AnonClassDeclaration' => 'Mago prints `new class($a)`; the sniff wants `new class ($a)` when there are arguments, a space Mago has no setting for.',
        'PSR12.ControlStructures.ControlStructureSpacing' => 'Mago keeps `if (foo(` on one line when the condition is one call broken over lines; the sniff wants the call on its own line.',
        'PSR12.Operators.OperatorSpacing' => 'Mago prints `catch (A|B $e)`; the sniff wants spaces around that `|`.',
        'PSR2.ControlStructures.ControlStructureSpacing' => 'The sniff refuses a condition starting on the line after its parenthesis, which PSR-12 asks for and Mago keeps.',
        'PSR2.Methods.FunctionCallSignature' => 'Mago leaves a call alone when its only argument is a string spanning several lines, and keeps a blank line between two arguments.',
        'Squiz.Functions.MultiLineFunctionDeclaration' => 'Mago keeps the `use` list of a closure on one line when only its parameters are broken over lines.',
        'Squiz.WhiteSpace.CastSpacing' => 'Mago keeps the spaces inside `( int )`.',
        'Generic.WhiteSpace.ArbitraryParenthesesSpacing' => 'Mago keeps a line break inside the parentheses; the sniff accepts it with `ignoreNewlines` only.',
        'Generic.Arrays.ArrayIndent' => 'Mago indents a multi-line array from the start of its line; the sniff from its opening bracket\'s when it differs.',
        'Generic.WhiteSpace.GotoTargetSpacing' => 'Mago keeps a comment between a label and its colon.',
        'PEAR.Classes.ClassDeclaration' => 'Mago keeps a comment on the line of the opening brace.',
        'PEAR.ControlStructures.ControlSignature' => 'Mago keeps a `match` written on one line as it is.',
        'PEAR.Functions.FunctionCallSignature' => 'Mago keeps the first argument on the line of the parenthesis when only that argument spans several lines.',
        'PEAR.Functions.FunctionDeclaration' => 'Mago breaks a long parameter list its own way.',
        'PEAR.WhiteSpace.ScopeClosingBrace' => 'Mago leaves the braces of a template, between `?>` and `<?php`, as written.',
        'PSR12.ControlStructures.BooleanOperatorPlacement' => 'Mago puts every operator at the start of the line, whatever `allowOnly` asks.',
        'PSR12.Files.DeclareStatement' => 'Mago keeps comments inside a `declare`, the case of its directive, and `declare(ticks=1) {}` on one line.',
        'PSR12.Files.FileHeader' => 'Mago sets the blank lines between the blocks but does not reorder them.',
        'PSR12.Traits.UseDeclaration' => 'Mago splits the statement but does not move a trait `use` up to the top of the class.',
        'PSR2.Classes.PropertyDeclaration' => 'Mago orders and spaces the modifiers; it does not report `var`, a missing visibility, a leading underscore or `public $a, $b;`.',
        'PSR2.ControlStructures.SwitchDeclaration' => 'Mago lays the cases out; it does not ask for a comment where a case falls through, nor remove the braces around its body. `case 1;` stays too: add the lint rule `deprecated-switch-semicolon`.',
        'PSR2.Methods.MethodDeclaration' => 'Mago orders the modifiers but does not report a leading underscore.',
        'Squiz.Classes.ClassDeclaration' => 'Mago does not report several classes in one file here: `single-class-per-file` does.',
        'Squiz.Commenting.DocCommentAlignment' => 'Mago aligns the stars but not the text after them.',
        'Squiz.WhiteSpace.ControlStructureSpacing' => 'Mago removes blank lines inside the braces but keeps one after a control structure as written.',
        'Squiz.WhiteSpace.OperatorSpacing' => 'The sniff also reports an operator at the start of a line, where Mago puts it, unless `ignoreNewlines` is set.',
        'Squiz.Arrays.ArrayDeclaration' => 'Mago neither aligns the arrows nor indents from the opening bracket.',
        self::SLEVOMAT.'ControlStructures.LanguageConstructWithParentheses' => 'Mago keeps, and adds, the parentheses of `exit()` and `die()`.',
        self::SLEVOMAT.'Namespaces.NamespaceDeclaration' => 'Mago keeps `namespace Foo {}` and a comment before the semicolon.',
        self::SLEVOMAT.'Namespaces.NamespaceSpacing' => 'Mago keeps a comment right above the namespace.',
        self::SLEVOMAT.'Whitespaces.DuplicateSpaces' => 'Mago leaves the inside of comments alone.',
        self::SLEVOMAT.'Classes.ConstantSpacing' => 'Mago keeps the blank lines between two constants as written.',
        self::SLEVOMAT.'Classes.PropertySpacing' => 'Mago keeps the blank lines between two properties as written.',
        self::SLEVOMAT.'Classes.EnumCaseSpacing' => 'Mago keeps the blank lines between two cases as written.',
        self::SLEVOMAT.'Classes.TraitUseDeclaration' => 'Mago does not split a `use` with adaptations: `use A, B { … }`.',
        self::SLEVOMAT.'PHP.UselessParentheses' => 'Mago keeps parentheses around an arithmetic operand, such as `($a * $b) / $c`.',
    ];

    /** Sniff → the lint rules reporting the same lines. */
    private const array LINTED = [
        'Generic.Files.OneObjectStructurePerFile' => ['single-class-per-file'],
        'Generic.PHP.BacktickOperator' => ['no-shell-execute-string'],
        'Generic.PHP.DisallowRequestSuperglobal' => ['no-request-variable'],
        'Generic.PHP.NoSilencedErrors' => ['no-error-control-operator'],
        'Generic.PHP.DiscourageGoto' => ['no-goto'],
        'PEAR.Commenting.InlineComment' => ['no-hash-comment'],
        'Squiz.PHP.Eval' => ['no-eval'],
        self::SLEVOMAT.'Classes.UselessLateStaticBinding' => ['redundant-static'],
        self::SLEVOMAT.'Commenting.EmptyComment' => ['no-empty-comment'],
        self::SLEVOMAT.'ControlStructures.DisallowContinueWithoutIntegerOperandInSwitch' => ['switch-continue-to-break'],
        self::SLEVOMAT.'ControlStructures.DisallowEmpty' => ['no-empty'],
        self::SLEVOMAT.'ControlStructures.DisallowShortTernaryOperator' => ['no-shorthand-ternary'],
        self::SLEVOMAT.'ControlStructures.RequireNullCoalesceEqualOperator' => ['use-compound-assignment', 'prefer-null-coalescing-assignment'],
        self::SLEVOMAT.'Functions.StrictCall' => ['strict-behavior'],
        self::SLEVOMAT.'Operators.DisallowEqualOperators' => ['identity-comparison'],
        self::SLEVOMAT.'Operators.RequireCombinedAssignmentOperator' => ['use-compound-assignment'],
        self::SLEVOMAT.'PHP.UselessSemicolon' => ['no-noop'],
        self::SLEVOMAT.'TypeHints.NullableTypeForNullDefaultValue' => ['explicit-nullable-param'],
        self::SLEVOMAT.'Variables.DisallowVariableVariable' => ['no-variable-variable'],
    ];

    /** Sniff → lint rules reporting most of the same lines, and how they differ. */
    private const array NEARLY_LINTED = [
        self::SLEVOMAT.'Functions.UnusedInheritedVariablePassedToClosure' => [['no-unused-closure-capture'], 'Mago leaves out a variable captured by reference.'],
        'Generic.NamingConventions.ConstructorName' => [['no-legacy-constructor'], 'Mago reports a method named after its class, not a call to one: `parent::Foo()`.'],
        'PEAR.Functions.ValidDefaultValue' => [['optional-param-order'], 'Mago also reports `Foo $a = null` before a required parameter, which PHP 8.1 deprecates.'],
        'Squiz.PHP.GlobalKeyword' => [['no-global'], 'Mago also reports `$GLOBALS`.'],
        'Generic.CodeAnalysis.AssignmentInCondition' => [['no-assign-in-condition'], 'Mago reports the first line of the condition, not a `switch` or a `case`, and also `if (CONSTANT = 1)`.'],
        'Generic.CodeAnalysis.EmptyPHPStatement' => [['no-noop'], 'Mago also reports an expression without effect, and does not report an empty `<?php ?>`.'],
        'Generic.CodeAnalysis.EmptyStatement' => [['no-empty-catch-clause', 'no-empty-loop'], 'Mago reports an empty `catch` and an empty loop, not an empty `if`, `else`, `switch` or `try`. It reports a `catch` that only holds a comment.'],
        'Generic.CodeAnalysis.ForLoopShouldBeWhileLoop' => [['prefer-while-loop'], 'Mago also reports `for (;;)`-like loops without a condition.'],
        'Generic.CodeAnalysis.UnconditionalIfStatement' => [['constant-condition'], 'Mago reports more constant conditions than `true` and `false`, but not on an `elseif`.'],
        'Generic.CodeAnalysis.UnnecessaryFinalModifier' => [['no-redundant-final'], 'Mago checks methods, not constants or properties.'],
        'Generic.CodeAnalysis.UselessOverridingMethod' => [['no-redundant-method-override'], 'Mago does not report a method whose parent call drops the return value or a parameter with a default.'],
        'Generic.Commenting.Fixme' => [['tagged-fixme'], 'Mago accepts a FIXME that names an owner or an issue, such as `FIXME(@name)` or `FIXME(#123)`, and reports a docblock on its first line.'],
        'Generic.Commenting.Todo' => [['tagged-todo'], 'Mago accepts a TODO that names an owner or an issue, such as `TODO(@name)` or `TODO(#123)`, and reports a docblock on its first line.'],
        'Generic.ControlStructures.InlineControlStructure' => [['block-statement'], 'Mago reports the statement without braces, the sniff its keyword, a line above when they are apart. Mago also reports an empty body: `while (next());`.'],
        'Generic.Files.InlineHTML' => [['no-inline'], 'Mago reports every block of HTML, the sniff the first one.'],
        'Generic.Files.OneClassPerFile' => [['single-class-per-file'], 'Mago counts classes, interfaces, traits and enums together.'],
        'Generic.Files.OneInterfacePerFile' => [['single-class-per-file'], 'Mago counts classes, interfaces, traits and enums together.'],
        'Generic.Files.OneTraitPerFile' => [['single-class-per-file'], 'Mago counts classes, interfaces, traits and enums together.'],
        'Generic.NamingConventions.UpperCaseConstantName' => [['constant-name'], 'Mago checks `const`, not `define()`.'],
        'Generic.Strings.UnnecessaryStringConcat' => [['no-redundant-string-concat'], 'Mago reports two strings joined on one line, whatever they hold; the sniff leaves out PHP tags and reports strings joined over several lines.'],
        'PSR1.Classes.ClassDeclaration' => [['single-class-per-file', 'require-namespace'], 'Mago reports a missing namespace once per file, and code without a class too.'],
        'PSR1.Files.SideEffects' => [['no-side-effects-with-declarations'], 'Mago reports the statement with the side effect, the sniff the first line of the file.'],
        'PSR12.Keywords.ShortFormTypeKeywords' => [['deprecated-cast'], 'Mago reports `(integer)`, `(boolean)` and `(double)` once `php-version` is 8.5, which deprecates them.'],
        'Squiz.Classes.ClassFileName' => [['file-name'], 'Mago leaves out a file declaring several classes.'],
        'Squiz.Classes.SelfMemberReference' => [['prefer-self'], 'Mago reports the class name used instead of `self`; the formatter does the case and the spacing.'],
        'Squiz.Commenting.EmptyCatchComment' => [['no-empty-catch-clause'], 'Mago reports an empty `catch` even with a comment.'],
        'Squiz.Operators.ComparisonOperatorUsage' => [['identity-comparison'], 'Mago reports `==` and `!=`, not `if ($value)` or `!$value`.'],
        'Squiz.PHP.DisallowMultipleAssignments' => [['no-multi-assignments', 'no-assign-in-condition'], 'Mago reports `$a = $b = 1` and an assignment in a condition, `while ($row = next())` included; not an assignment in an argument or an index.'],
        self::SLEVOMAT.'Classes.RequireSelfReference' => [['prefer-self', 'prefer-self-return-type'], 'Mago does not check attributes.'],
        self::SLEVOMAT.'ControlStructures.AssignmentInCondition' => [['no-assign-in-condition'], 'Mago reports `while ($a = 1)` too, whatever the ruleset\'s options, and not an assignment inside a call or a comparison.'],
        self::SLEVOMAT.'ControlStructures.EarlyExit' => [['prefer-early-return', 'prefer-early-continue', 'no-redundant-else'], 'Mago has three narrower rules: a function ending on an `if`, a loop ending on one, and an `else` after a `return`.'],
        self::SLEVOMAT.'ControlStructures.RequireYodaComparison' => [['yoda-conditions'], 'Mago does not check two constant operands, and wants a call on the left of a variable.'],
        self::SLEVOMAT.'Files.TypeNameMatchesFileName' => [['file-name'], 'Mago checks the name of the file, not its directory.'],
        self::SLEVOMAT.'Functions.RequireArrowFunction' => [['prefer-arrow-function'], 'Mago leaves a closure spanning several lines alone.'],
        self::SLEVOMAT.'Functions.StaticClosure' => [['prefer-static-closure'], 'Mago only reports a closure passed as an argument or assigned.'],
        self::SLEVOMAT.'Functions.UselessParameterDefaultValue' => [['optional-param-order'], 'Mago reports the first optional parameter before a required one.'],
        self::SLEVOMAT.'Namespaces.FullyQualifiedGlobalConstants' => [['ambiguous-constant-access'], 'Mago leaves a name imported with `use const` alone.'],
        self::SLEVOMAT.'Namespaces.FullyQualifiedGlobalFunctions' => [['ambiguous-function-call'], 'Mago leaves a name imported with `use function` alone.'],
        self::SLEVOMAT.'Namespaces.ReferenceUsedNamesOnly' => [['no-fully-qualified-global-class-like', 'no-fully-qualified-global-function', 'no-fully-qualified-global-constant'], 'Mago checks names of the global namespace and of others alike, functions and constants included; the ruleset\'s exceptions are not translated.'],
        self::SLEVOMAT.'Namespaces.UnusedUses' => [['no-redundant-use'], 'Mago reports an unused import only in a file with a namespace or a class, and also redundant ones. It reads names in docblocks its own way.'],
        self::SLEVOMAT.'Namespaces.UseFromSameNamespace' => [['no-redundant-use'], 'Mago\'s rule also reports unused and redundant imports.'],
        self::SLEVOMAT.'Numbers.RequireNumericLiteralSeparator' => [['readable-literal'], 'Mago asks for separators from five digits on by default, and in octal numbers.'],
        self::SLEVOMAT.'Variables.UnusedVariable' => [['no-redundant-variable'], 'Mago does not report a variable written several times, or an unused `foreach` key. It reports the unused variable of a `catch`.'],
        self::SLEVOMAT.'Variables.UselessVariable' => [['inline-variable-return'], 'Mago reports `$a = …; return $a;`, not `$a += 1; return $a;`.'],
    ];

    /** Why Mago has nothing for a sniff. */
    private const array MISSING = [
        'PSR12.Files.ImportStatement' => 'Mago keeps the leading backslash of `use \\Foo\\Bar;`.',
        self::SLEVOMAT.'Namespaces.UseDoesNotStartWithBackslash' => 'Mago keeps the leading backslash of `use \\Foo\\Bar;`.',
        self::SLEVOMAT.'Namespaces.UselessAlias' => 'Mago keeps `use Foo\\Bar as Bar;`.',
        'Squiz.Formatting.OperatorBracket' => 'Mago removes the brackets this sniff asks for.',
        'Squiz.WhiteSpace.FunctionClosingBraceSpace' => 'Mago removes the blank line this sniff asks for.',
        self::SLEVOMAT.'TypeHints.NullTypeHintOnLastPosition' => 'The sniff reads docblocks, which Mago does not rewrite.',
        'Generic.Files.ByteOrderMark' => 'Mago keeps a byte order mark.',
        'Generic.PHP.DisallowAlternativePHPTags' => 'PHP 7 no longer knows these tags.',
        'PSR2.ControlStructures.ElseIfDeclaration' => 'Mago keeps `else if`. A Mago built from the marilenaRM/mago fork (branch `feat/formatter-prefer-elseif`) rewrites it with `prefer-elseif = true`.',
        'PSR12.Namespaces.CompoundNamespaceDepth' => '',
        'PSR12.Properties.ConstantVisibility' => 'Mago has no rule for a missing visibility.',
        'Squiz.Scope.MethodScope' => 'Mago has no rule for a missing visibility.',
    ];

    /**
     * What Mago prints, for the properties that decide it: another value makes the translation approximate.
     * A property neither here nor read by the translation is compared with the sniff's own default.
     */
    private const array PRINTED = [
        'Squiz.ControlStructures.ForEachLoopDeclaration' => ['requiredSpacesAfterOpen' => 0, 'requiredSpacesBeforeClose' => 0],
        'Squiz.ControlStructures.ForLoopDeclaration' => ['requiredSpacesAfterOpen' => 0, 'requiredSpacesBeforeClose' => 0],
        'Squiz.Functions.FunctionDeclarationArgumentSpacing' => ['equalsSpacing' => 1, 'requiredSpacesAfterOpen' => 0, 'requiredSpacesBeforeClose' => 0],
    ];

    /** An empty body on two lines, `{` then `}`. */
    private const array EXPANDED_BRACES = [
        'inline-empty-classlike-braces' => false,
        'inline-empty-function-braces' => false,
        'inline-empty-method-braces' => false,
        'inline-empty-constructor-braces' => false,
        'inline-empty-closure-braces' => false,
        'inline-empty-anonymous-class-braces' => false,
    ];

    /** Properties a translation reads, or that change nothing to it. */
    private const array READ = [
        'Generic.ControlStructures.InlineControlStructure' => ['error'],
        'Generic.Files.LineEndings' => ['eolChar'],
        'Generic.Files.LineLength' => ['lineLimit', 'absoluteLineLimit'],
        'Generic.Formatting.SpaceAfterCast' => ['spacing'],
        'Generic.Formatting.SpaceAfterNot' => ['spacing'],
        'Generic.Metrics.CyclomaticComplexity' => ['complexity', 'absoluteComplexity'],
        'Generic.Metrics.NestingLevel' => ['nestingLevel', 'absoluteNestingLevel'],
        'Generic.PHP.ForbiddenFunctions' => ['forbiddenFunctions', 'error'],
        'Generic.PHP.NoSilencedErrors' => ['error'],
        'Generic.WhiteSpace.ScopeIndent' => ['indent', 'exact', 'tabIndent', 'ignoreIndentationTokens'],
        'Squiz.ControlStructures.ForLoopDeclaration' => ['ignoreNewlines'],
        'Squiz.PHP.DiscouragedFunctions' => ['forbiddenFunctions', 'error'],
        'Squiz.Strings.ConcatenationSpacing' => ['spacing', 'ignoreNewlines'],
        'Squiz.WhiteSpace.SuperfluousWhitespace' => ['ignoreBlankLines'],
        self::SLEVOMAT.'Classes.EmptyLinesAroundClassBraces' => ['linesCountAfterOpeningBrace', 'linesCountBeforeClosingBrace'],
        self::SLEVOMAT.'Functions.ArrowFunctionDeclaration' => ['spacesCountAfterKeyword'],
    ];

    public function __construct(private readonly CsFixerMapping $fixers = new CsFixerMapping())
    {
    }

    public function translate(Sniff $sniff, Ruleset $ruleset): Translation
    {
        $translation = $this->translateSniff($sniff, $ruleset);
        if (Status::Missing === $translation->status) {
            return $translation;
        }

        $notes = $this->differences($sniff);
        if ([] === $notes) {
            return $translation;
        }

        return new Translation($translation->sourceRule, Status::Approximate, $translation->lintRules, $translation->analyzerCodes, $translation->analyzerSettings, [...$translation->notes, ...$notes], formatterSettings: $translation->formatterSettings);
    }

    /**
     * What the ruleset sets that the translation leaves out.
     *
     * @return list<string>
     */
    private function differences(Sniff $sniff): array
    {
        $notes = [];
        $printed = self::PRINTED[$sniff->code] ?? [];
        foreach ($sniff->properties as $property => $value) {
            if (isset($printed[$property])) {
                if ($printed[$property] !== $sniff->int($property)) {
                    $notes[] = \sprintf('Mago prints as `%s` = %d does.', $property, $printed[$property]);
                }
            } elseif (!\in_array($property, self::READ[$sniff->code] ?? [], true) && $this->text($value) !== $this->text($sniff->defaults[$property] ?? null)) {
                $notes[] = \sprintf('`%s` = %s is not translated.', $property, $this->text($value));
            }
        }

        $silenced = array_values(array_filter($sniff->silenced, static fn (string $message): bool => !\in_array($message, self::HARMLESS[$sniff->code] ?? [], true)));
        if (null !== $sniff->only) {
            $notes[] = \sprintf('The ruleset only runs `%s`; Mago covers the whole sniff.', implode('`, `', $sniff->only));
        } elseif ([] !== $silenced) {
            $notes[] = \sprintf('The ruleset silences `%s`; Mago does not.', implode('`, `', $silenced));
        }

        return $notes;
    }

    /** Messages a standard silences where Mago has nothing to say either, or prints code the sniff accepts. */
    private const array HARMLESS = [
        'Generic.PHP.DisallowShortOpenTag' => ['EchoFound'],
        'PSR2.Methods.FunctionCallSignature' => ['SpaceAfterCloseBracket', 'OpeningIndent'],
        'Squiz.ControlStructures.ForEachLoopDeclaration' => ['AsNotLower', 'SpaceAfterOpen', 'SpaceBeforeClose'],
        'Squiz.ControlStructures.ForLoopDeclaration' => ['SpacingAfterOpen', 'SpacingBeforeClose'],
        'Squiz.WhiteSpace.SuperfluousWhitespace' => ['StartFile', 'EndFile', 'EmptyLines'],
    ];

    private function text(mixed $value): string
    {
        return match (true) {
            \is_bool($value) => $value ? 'true' : 'false',
            \is_scalar($value) => (string) $value,
            default => (string) json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
        };
    }

    private function translateSniff(Sniff $sniff, Ruleset $ruleset): Translation
    {
        $code = $sniff->code;
        if (\in_array($code, self::FORMATTED, true)) {
            return $this->format($code, Status::Equivalent, []);
        }
        if (isset(self::NEARLY_FORMATTED[$code])) {
            return $this->format($code, Status::Approximate, [], self::NEARLY_FORMATTED[$code]);
        }
        if (isset(self::LINTED[$code])) {
            return $this->lint($code, Status::Equivalent, self::LINTED[$code]);
        }
        if (isset(self::NEARLY_LINTED[$code])) {
            return $this->lint($code, Status::Approximate, ...self::NEARLY_LINTED[$code]);
        }
        if (isset(self::MISSING[$code])) {
            return Translation::missing($code, ...array_filter([self::MISSING[$code]]));
        }

        $slevomat = str_starts_with($code, self::SLEVOMAT) ? substr($code, \strlen(self::SLEVOMAT)) : null;

        return null === $slevomat ? $this->builtIn($sniff, $ruleset) : $this->slevomat($sniff, $slevomat);
    }

    private function builtIn(Sniff $sniff, Ruleset $ruleset): Translation
    {
        $code = $sniff->code;

        return match ($code) {
            'Generic.Arrays.DisallowLongArraySyntax' => $this->fixer($code, Status::Equivalent, 'array_syntax', ['syntax' => 'short']),
            'Generic.Arrays.DisallowShortArraySyntax' => $this->fixer($code, Status::Approximate, 'array_syntax', ['syntax' => 'long'], 'The sniff also reports the destructuring of `foreach ($a as $b => [$c])`, which is not an array.'),
            'Generic.Classes.OpeningBraceSameLine' => $this->format($code, Status::Approximate, ['classlike-brace-style' => 'same_line'], 'Mago keeps a comment on the line of the brace.'),
            'Generic.CodeAnalysis.UnusedFunctionParameter' => new Translation($code, Status::Approximate, analyzerCodes: ['unused-parameter'], analyzerSettings: ['find-unused-parameters' => true], notes: ['Mago reports a parameter even before a used one, and leaves out one a parent method or an interface asks for, once it can read them (keep `vendor` in `[source] includes`).']),
            'Generic.Files.LineLength' => $this->lineLength($sniff, $ruleset),
            'Generic.Formatting.MultipleStatementAlignment' => $this->format($code, Status::Approximate, ['align-assignment-like' => true], 'Mago aligns every group of assignments, whatever `maxPadding` allows, and lines up the values instead of the operators\' last character.'),
            'Generic.Formatting.SpaceAfterCast' => $this->format($code, $this->status($sniff->int('spacing', 1) < 2), ['space-after-cast-unary-prefix-operators' => 0 !== $sniff->int('spacing', 1)], ...$this->note($sniff->int('spacing', 1) > 1, 'Mago prints one space.')),
            'Generic.Formatting.SpaceBeforeCast' => $this->format($code, Status::Approximate, [], 'The sniff also wants a space after an opening bracket, `foo( (int) $a)`; Mago prints none.'),
            'Generic.Formatting.SpaceAfterNot' => $this->format($code, $this->status($sniff->int('spacing', 1) < 2), ['space-after-logical-not-unary-prefix-operator' => 0 !== $sniff->int('spacing', 1)], ...$this->note($sniff->int('spacing', 1) > 1, 'Mago prints one space.')),
            'Generic.Functions.OpeningFunctionBraceBsdAllman' => $this->functionBraces($sniff, 'next_line'),
            'Generic.Functions.OpeningFunctionBraceKernighanRitchie' => $this->functionBraces($sniff, 'same_line'),
            'Generic.Metrics.CyclomaticComplexity' => $this->lint($code, Status::Approximate, ['cyclomatic-complexity' => ['threshold' => Migration::NEVER, 'method-threshold' => $sniff->int('complexity', 10)]], 'Mago has no limit of its own for a function outside a class.'),
            'Generic.Metrics.NestingLevel' => $this->lint($code, Status::Approximate, ['excessive-nesting' => ['threshold' => Migration::NEVER, 'function-like-threshold' => $sniff->int('nestingLevel', 5)]], 'Mago reports the block nested too deep, the sniff the function.'),
            'Generic.NamingConventions.CamelCapsFunctionName', 'Squiz.NamingConventions.ValidFunctionName', 'PEAR.NamingConventions.ValidFunctionName' => $this->lint($code, Status::Approximate, ['function-name' => ['camel' => true, 'either' => false], 'method-name' => ['camel' => true, 'either' => false]], 'Mago accepts consecutive capitals (`parseDSN`) and also reports leading underscores.'),
            'PSR1.Methods.CamelCapsMethodName' => $this->lint($code, Status::Equivalent, ['method-name' => ['camel' => true, 'either' => false]]),
            'Generic.NamingConventions.AbstractClassNamePrefix' => $this->lint($code, Status::Approximate, ['class-name' => ['psr' => true]], 'Mago\'s rule also wants the class name in PascalCase.'),
            'Generic.NamingConventions.InterfaceNameSuffix' => $this->lint($code, Status::Approximate, ['interface-name' => ['psr' => true]], 'Mago\'s rule also wants the name in PascalCase, and the suffix with that case.'),
            'Generic.NamingConventions.TraitNameSuffix' => $this->lint($code, Status::Approximate, ['trait-name' => ['psr' => true]], 'Mago\'s rule also wants the name in PascalCase, and the suffix with that case.'),
            'Squiz.Classes.ValidClassName', 'PEAR.NamingConventions.ValidClassName' => $this->lint($code, 'Squiz.Classes.ValidClassName' === $code ? Status::Equivalent : Status::Approximate, [
                'class-name' => ['psr' => $ruleset->has('Generic.NamingConventions.AbstractClassNamePrefix')],
                'interface-name' => ['psr' => $ruleset->has('Generic.NamingConventions.InterfaceNameSuffix')],
                'trait-name' => ['psr' => $ruleset->has('Generic.NamingConventions.TraitNameSuffix')],
                'enum-name' => [],
            ], ...$this->note('Squiz.Classes.ValidClassName' !== $code, 'Mago refuses the underscores PEAR separates words with: `Valid_Name`.')),
            'Generic.PHP.ForbiddenFunctions', 'Squiz.PHP.DiscouragedFunctions' => $this->forbiddenFunctions($code, $ruleset),
            'Generic.PHP.LowerCaseConstant' => $this->fixer($code, Status::Equivalent, 'constant_case', ['case' => 'lower']),
            'Generic.PHP.UpperCaseConstant' => $this->fixer($code, Status::Equivalent, 'constant_case', ['case' => 'upper']),
            // The sniff has a message for `<?=` too, which PSR-12 silences.
            'Generic.PHP.DisallowShortOpenTag' => $this->lint($code, $this->status(!$sniff->runs('EchoFound')), ['no-short-opening-tag'], ...$this->note($sniff->runs('EchoFound'), 'Mago does not report `<?=`.')),
            'Squiz.WhiteSpace.ScopeClosingBrace' => $this->format($code, Status::Approximate, self::EXPANDED_BRACES, 'Mago leaves the braces of a template, between `?>` and `<?php`, as written.'),
            // PSR-12 silences the message on what comes before `<?php`.
            'Squiz.WhiteSpace.SuperfluousWhitespace' => $this->format($code, $this->status(!$sniff->runs('StartFile')), [], ...$this->note($sniff->runs('StartFile'), 'Mago keeps blank lines before `<?php`.')),
            'Generic.PHP.RequireStrictTypes' => $this->lint($code, Status::Approximate, ['strict-types' => ['allow-disabling' => false]], 'Mago leaves out a file without any code to check.'),
            'Generic.PHP.Syntax' => $this->format($code, Status::Approximate, [], 'Mago parses the code itself: `mago lint` and `mago fmt` fail on a file that is not PHP, with its own messages.'),
            'Generic.WhiteSpace.DisallowSpaceIndent' => $this->format($code, Status::Approximate, ['use-tabs' => true], 'Mago leaves HTML and the inside of comments as written.'),
            'Generic.WhiteSpace.DisallowTabIndent' => $this->format($code, Status::Approximate, ['use-tabs' => false], 'Mago leaves HTML and tabs inside a comment as written.'),
            'Generic.WhiteSpace.ScopeIndent' => $this->format($code, Status::Approximate, $sniff->bool('tabIndent') ? ['use-tabs' => true] : ['use-tabs' => false, 'tab-width' => $sniff->int('indent', 4)], 'Mago leaves the HTML of a template, and the PHP indented with it, as written.'),
            'PSR2.Files.ClosingTag', 'Zend.Files.ClosingTag' => $this->fixer($code, Status::Equivalent, 'no_closing_tag'),
            'PSR2.Namespaces.UseDeclaration' => $this->format($code, Status::Approximate, ['expand-use-groups' => true], 'Mago does not move an import above or below other code. It also expands `use A\\{B, C}`, which PSR-12 accepts.'),
            'Squiz.Strings.ConcatenationSpacing' => $this->fixer(
                $code,
                $this->status($sniff->int('spacing') < 2 && $sniff->bool('ignoreNewlines')),
                'concat_space',
                ['spacing' => 0 === $sniff->int('spacing') ? 'none' : 'one'],
                ...$this->note(!$sniff->bool('ignoreNewlines'), 'The sniff also reports a dot at the start of a line, where Mago puts it, unless `ignoreNewlines` is set.'),
                ...$this->note($sniff->int('spacing') > 1, 'Mago prints one space.'),
            ),
            'Squiz.Strings.DoubleQuoteUsage' => $this->format($code, Status::Approximate, ['single-quote' => true], 'Mago leaves a string holding a variable or an escape sequence in double quotes; the sniff reports it.'),
            'Squiz.WhiteSpace.MemberVarSpacing' => $this->format($code, Status::Approximate, ['empty-line-after-property' => true], 'Mago leaves no blank line before the first property, where the sniff wants one.'),
            default => Translation::missing($code),
        };
    }

    private function slevomat(Sniff $sniff, string $name): Translation
    {
        $code = $sniff->code;

        return match ($name) {
            'Arrays.TrailingArrayComma', 'Functions.RequireTrailingCommaInCall', 'Functions.RequireTrailingCommaInClosureUse', 'Functions.RequireTrailingCommaInDeclaration' => $this->format($code, Status::Equivalent, ['trailing-comma' => true]),
            'Functions.DisallowTrailingCommaInCall', 'Functions.DisallowTrailingCommaInClosureUse', 'Functions.DisallowTrailingCommaInDeclaration' => $this->format($code, Status::Equivalent, ['trailing-comma' => false]),
            'Attributes.DisallowAttributesJoining' => $this->format($code, Status::Approximate, ['separate-attributes' => true], 'Mago keeps the attributes of a parameter joined.'),
            'Classes.EmptyLinesAroundClassBraces' => $this->format(
                $code,
                // None at all is what Mago prints on its own.
                $this->status(0 === $sniff->int('linesCountAfterOpeningBrace', 1) && 0 === $sniff->int('linesCountBeforeClosingBrace', 1)),
                ['empty-line-after-class-like-open' => $sniff->int('linesCountAfterOpeningBrace', 1) > 0, 'empty-line-before-class-like-close' => $sniff->int('linesCountBeforeClosingBrace', 1) > 0],
                ...$this->note($sniff->int('linesCountAfterOpeningBrace', 1) > 0 || $sniff->int('linesCountBeforeClosingBrace', 1) > 0, 'Mago puts no blank line in an empty body, and one at most in the others.'),
            ),
            'ControlStructures.NewWithParentheses' => $this->fixer($code, Status::Equivalent, 'new_with_parentheses', ['named_class' => true]),
            'ControlStructures.NewWithoutParentheses' => $this->fixer($code, Status::Equivalent, 'new_with_parentheses', ['named_class' => false]),
            'Files.LineLength' => $this->format($code, Status::Approximate, ['print-width' => $sniff->int('lineLengthLimit', 120)], 'Mago breaks the code it can, not comments, strings or long names.'),
            'Functions.ArrowFunctionDeclaration' => $this->format($code, Status::Equivalent, ['space-before-arrow-function-parameter-list-parenthesis' => 0 !== $sniff->int('spacesCountAfterKeyword', 1)]),
            'Functions.UnusedParameter' => new Translation($code, Status::Approximate, analyzerCodes: ['unused-parameter'], analyzerSettings: ['find-unused-parameters' => true], notes: ['Mago reports a parameter even before a used one, and leaves out one a parent method or an interface asks for, once it can read them (keep `vendor` in `[source] includes`).']),
            'Namespaces.AlphabeticallySortedUses' => $this->format($code, Status::Approximate, ['sort-uses' => 'alphanumeric-ascending', 'separate-use-types' => true], 'Mago sorts without regard to case, one group per kind of import.'),
            'Namespaces.DisallowGroupUse', 'Namespaces.MultipleUsesPerLine' => $this->format($code, Status::Equivalent, ['expand-use-groups' => true]),
            'Namespaces.UseSpacing' => $this->format($code, Status::Approximate, ['separate-use-types' => $sniff->int('linesCountBetweenDifferentTypeOfUse') > 0], 'Mago keeps a comment on the line of the import.'),
            'TypeHints.DeclareStrictTypes' => $this->lint($code, Status::Approximate, ['strict-types' => ['allow-disabling' => false]], 'Mago reports a missing declaration; the formatter prints it as PSR-12 does, whatever the ruleset\'s spacing.'),
            default => Translation::missing($code),
        };
    }

    private function lineLength(Sniff $sniff, Ruleset $ruleset): Translation
    {
        $limit = $sniff->int('lineLimit', 80);
        // Over `lineLimit` the sniff only warns.
        if (!$ruleset->warnings || !$sniff->runs('TooLong')) {
            $limit = $sniff->int('absoluteLineLimit', 100);
            if (0 === $limit) {
                return Translation::missing($sniff->code, 'The ruleset hides its warnings, and sets no `absoluteLineLimit`: it reports nothing.');
            }
        }

        return $this->format($sniff->code, Status::Approximate, ['print-width' => $limit], 'Mago breaks the code it can, not comments, strings or long names. To reformat less code at first, raise `print-width`: at 1000, Mago breaks no line for its length.');
    }

    private function functionBraces(Sniff $sniff, string $style): Translation
    {
        $settings = [];
        if (false !== ($sniff->properties['checkFunctions'] ?? true)) {
            $settings = ['function-brace-style' => $style, 'method-brace-style' => $style];
        }
        if ($sniff->bool('checkClosures')) {
            $settings['closure-brace-style'] = $style;
        }

        return $this->format($sniff->code, Status::Approximate, $settings, 'Mago keeps the brace of a function whose parameters are broken over lines on the line of the closing parenthesis, as PSR-12 asks.');
    }

    /**
     * Both sniffs become one rule, with one list.
     */
    private function forbiddenFunctions(string $code, Ruleset $ruleset): Translation
    {
        $functions = [];
        foreach (['Generic.PHP.ForbiddenFunctions', 'Squiz.PHP.DiscouragedFunctions'] as $sniff) {
            $list = $ruleset->get($sniff)?->properties['forbiddenFunctions'] ?? null;
            $functions = [...$functions, ...array_map(strval(...), array_keys(\is_array($list) ? $list : []))];
        }

        return $this->lint($code, Status::Equivalent, ['disallowed-functions' => ['functions' => array_values(array_unique($functions))]]);
    }

    /**
     * @param array<string, bool|int|string> $settings
     */
    private function format(string $code, Status $status, array $settings, string ...$notes): Translation
    {
        return new Translation($code, $status, notes: array_values($notes), formatterSettings: $settings);
    }

    /**
     * @param list<string>|array<string, array<string, bool|int|float|string|list<string>>> $rules rule names, or rule => options
     */
    private function lint(string $code, Status $status, array $rules, string ...$notes): Translation
    {
        $lintRules = [];
        foreach ($rules as $rule => $options) {
            \is_string($options) ? $lintRules[$options] = self::ENABLED : $lintRules[(string) $rule] = [...self::ENABLED, ...$options];
        }

        return new Translation($code, $status, $lintRules, notes: array_values($notes));
    }

    /**
     * The settings or rules of the PHP-CS-Fixer fixer that rewrites what the sniff reports.
     *
     * @param array<string, mixed> $options
     */
    private function fixer(string $code, Status $status, string $fixer, array $options = [], string ...$notes): Translation
    {
        $translation = $this->fixers->translate($fixer, new Rules($code, [$fixer => $options], true));

        return new Translation($code, $status, $translation->lintRules, notes: array_values($notes), formatterSettings: $translation->formatterSettings);
    }

    private function status(bool $equivalent): Status
    {
        return $equivalent ? Status::Equivalent : Status::Approximate;
    }

    /**
     * @return list<string>
     */
    private function note(bool $applies, string $note): array
    {
        return $applies ? [$note] : [];
    }
}
