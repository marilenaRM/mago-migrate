<?php

declare(strict_types=1);

/*
 * Sniff => code it reports.
 *
 * - `same`: Mago does what the sniff asks. The sniff has nothing left to report once Mago formatted
 *   the code; or, for a lint rule, Mago reports the lines the sniff reports.
 * - `differs`: the difference the mapping's note tells about.
 *
 * SampleTest runs PHP_CodeSniffer and Mago on them.
 */

return [
    // The sniffs of PSR-12, with PSR-12's properties.
    'Generic.ControlStructures.InlineControlStructure' => [
        'same' => "<?php\n\nif (\$a) echo 1;\nforeach (\$b as \$c) echo \$c;\n",
        'differs' => "<?php\n\nif (\$a)\n    echo 1;\n",
    ],
    'Generic.Files.ByteOrderMark' => ['differs' => "\u{FEFF}<?php\n\n\$a = 1;\n"],
    'Generic.Files.LineEndings' => ['same' => "<?php\r\n\r\n\$a = 1;\r\n"],
    'Generic.Files.LineLength' => [
        'same' => "<?php\n\n\$result = someFunction(\$firstArgumentOfTheCall, \$secondArgumentOfTheCall, \$thirdArgumentOfTheCall, \$fourthArgumentOfTheCall);\n",
        'differs' => "<?php\n\n// ".str_repeat('A long comment. ', 10)."\n",
    ],
    'Generic.Formatting.DisallowMultipleStatements' => ['same' => "<?php\n\n\$a = 1; \$b = 2;\n"],
    'Generic.Functions.FunctionCallArgumentSpacing' => ['same' => "<?php\n\nfoo(\$a,\$b , \$c);\n"],
    'Generic.NamingConventions.UpperCaseConstantName' => [
        'same' => "<?php\n\nconst foo = 1;\n\nclass A\n{\n    public const bar = 1;\n    public const BAZ = 1;\n}\n",
        'differs' => "<?php\n\ndefine('foo', 1);\n",
    ],
    'Generic.PHP.DisallowAlternativePHPTags' => ['differs' => "<div>\n<% echo \$a; %>\n</div>\n<?php\n\$a = 1;\n"],
    'Generic.PHP.DisallowShortOpenTag' => ['same' => "<div>\n<? echo \$a; ?>\n<?= \$a ?>\n</div>\n"],
    'Generic.PHP.LowerCaseConstant' => ['same' => "<?php\n\n\$a = TRUE;\n\$b = Null;\n"],
    'Generic.PHP.LowerCaseKeyword' => [
        'same' => "<?php\n\nIF (\$a) {\n    ECHO 1;\n}\n",
        'differs' => "<?php\n\n\$a = \$b AND \$c;\n",
    ],
    'Generic.PHP.LowerCaseType' => ['same' => "<?php\n\nfunction foo(INT \$a): String\n{\n    return (STRING) \$a;\n}\n"],
    'Generic.WhiteSpace.DisallowTabIndent' => [
        'same' => "<?php\n\nif (\$a) {\n\techo 1;\n}\n",
        'differs' => "<?php\n\n\$a = 1; // one\ttwo\n",
    ],
    'Generic.WhiteSpace.IncrementDecrementSpacing' => ['same' => "<?php\n\n\$i ++;\n-- \$i;\n"],
    // It is approximate for templates mixing HTML and PHP on one line.
    'Generic.WhiteSpace.ScopeIndent' => [
        'same' => "<?php\n\nif (\$a) {\n  echo 1;\n      echo 2;\n}\n",
    ],
    'PEAR.Functions.ValidDefaultValue' => [
        'same' => "<?php\n\nfunction foo(\$a = 1, \$b)\n{\n}\n",
        'differs' => "<?php\n\nfunction foo(Foo \$a = null, \$b)\n{\n}\n",
    ],
    'PSR1.Classes.ClassDeclaration' => [
        'same' => "<?php\n\nnamespace App;\n\nclass A\n{\n}\n\nclass B\n{\n}\n",
        'differs' => "<?php\n\nfunction foo()\n{\n}\n",
    ],
    'PSR1.Files.SideEffects' => ['differs' => "<?php\n\nnamespace App;\n\necho 1;\n\nclass A\n{\n}\n"],
    'PSR1.Methods.CamelCapsMethodName' => ['same' => "<?php\n\nclass A\n{\n    public function do_it()\n    {\n    }\n\n    public function doIt()\n    {\n    }\n\n    public function DoIt()\n    {\n    }\n}\n"],
    'PSR12.Classes.AnonClassDeclaration' => [
        'same' => "<?php\n\n\$a = new class extends  Foo implements Bar{\n};\n",
        'differs' => "<?php\n\n\$a = new class (\$b) {\n    public \$c;\n};\n",
    ],
    'PSR12.Classes.ClassInstantiation' => ['same' => "<?php\n\n\$a = new Foo;\n"],
    'PSR12.Classes.ClosingBrace' => [
        'same' => "<?php\n\nclass A\n{\n} \$a = 1;\n",
        'differs' => "<?php\n\nclass A\n{\n} // end\n",
    ],
    'PSR12.Classes.OpeningBraceSpace' => ['same' => "<?php\n\nclass A\n{\n\n    public \$a;\n}\n"],
    'PSR12.ControlStructures.BooleanOperatorPlacement' => [
        'same' => "<?php\n\nif (\n    \$a &&\n    \$b\n    || \$c\n) {\n    echo 1;\n}\n",
    ],
    'PSR12.ControlStructures.ControlStructureSpacing' => [
        'same' => "<?php\n\nif (\$a\n    && \$b) {\n    echo 1;\n}\n",
        'differs' => "<?php\n\nif (foo(\n    \$a,\n    \$b,\n)) {\n    echo 1;\n}\n",
    ],
    'PSR12.Files.DeclareStatement' => [
        'same' => "<?php\n\ndeclare( strict_types = 1 );\n",
        'differs' => "<?php\n\ndeclare(ticks=1) {}\n",
    ],
    'PSR12.Files.FileHeader' => [
        'same' => "<?php\ndeclare(strict_types=1);\nnamespace App;\nuse Foo\\Bar;\nclass A extends Bar\n{\n}\n",
        'differs' => "<?php\n\nnamespace App;\n\nuse function Foo\\bar;\nuse Foo\\Bar;\n\nclass A extends Bar\n{\n}\n",
    ],
    'PSR12.Files.ImportStatement' => ['differs' => "<?php\n\nnamespace App;\n\nuse \\Foo\\Bar;\n\nnew Bar();\n"],
    'PSR12.Files.OpenTag' => ['same' => "<?php echo 1;\n"],
    'PSR12.Functions.NullableTypeDeclaration' => ['same' => "<?php\n\nfunction foo(? int \$a)\n{\n}\n"],
    'PSR12.Functions.ReturnTypeDeclaration' => ['same' => "<?php\n\nfunction foo() :int\n{\n    return 1;\n}\n"],
    'PSR12.Keywords.ShortFormTypeKeywords' => [
        // SampleTest sets no php-version: Mago takes the latest.
        'same' => "<?php\n\n\$a = (integer) \$b;\n\$c = (boolean) \$d;\n",
    ],
    'PSR12.Namespaces.CompoundNamespaceDepth' => ['differs' => "<?php\n\nnamespace App;\n\nuse Vendor\\Package\\{A\\B\\C};\n\nnew C();\n"],
    'PSR12.Operators.OperatorSpacing' => [
        'same' => "<?php\n\n\$a=\$b+\$c;\n",
        'differs' => "<?php\n\ntry {\n    foo();\n} catch (A | B \$e) {\n    bar();\n}\n",
    ],
    'PSR12.Properties.ConstantVisibility' => ['differs' => "<?php\n\nclass A\n{\n    const B = 1;\n}\n"],
    'PSR12.Traits.UseDeclaration' => [
        'same' => "<?php\n\nclass A\n{\n    use B, C;\n    public \$d;\n}\n",
        'differs' => "<?php\n\nclass A\n{\n    public \$d;\n\n    use B;\n}\n",
    ],
    'PSR2.Classes.ClassDeclaration' => ['same' => "<?php\n\nclass  A extends  B implements C,D {\n}\n"],
    'PSR2.Classes.PropertyDeclaration' => [
        'same' => "<?php\n\nclass A\n{\n    static public  int \$a;\n}\n",
        'differs' => "<?php\n\nclass A\n{\n    var \$a;\n    public \$b, \$c;\n}\n",
    ],
    'PSR2.ControlStructures.ElseIfDeclaration' => ['differs' => "<?php\n\nif (\$a) {\n    echo 1;\n} else if (\$b) {\n    echo 2;\n}\n"],
    'PSR2.ControlStructures.SwitchDeclaration' => [
        'same' => "<?php\n\nswitch (\$a) {\ncase 1 :\n    echo 1;\n    break;\n  default:\n      echo 2;\n}\n",
        'differs' => "<?php\n\nswitch (\$a) {\n    case 1:\n        echo 1;\n    default:\n        echo 2;\n}\n",
    ],
    'PSR2.Namespaces.NamespaceDeclaration' => ['same' => "<?php\n\nnamespace App;\n\$a = 1;\n"],
    'PSR2.Namespaces.UseDeclaration' => [
        'same' => "<?php\n\nnamespace App;\n\nuse Foo\\A, Foo\\B;\n\nnew A(new B());\n",
        'differs' => "<?php\n\nuse Foo\\A;\n\nnamespace App;\n\nnew A();\n",
    ],
    'PSR2.Files.ClosingTag' => ['same' => "<?php\n\n\$a = 1;\n?>\n"],
    'PSR2.Files.EndFileNewline' => ['same' => "<?php\n\n\$a = 1;"],
    'PSR2.Methods.FunctionCallSignature' => [
        'same' => "<?php\n\nfoo ( \$a );\nbar(\$a,\n    \$b);\n",
        'differs' => "<?php\n\nfoo(\n    \$a,\n\n    \$b\n);\n",
    ],
    'PSR2.Methods.FunctionClosingBrace' => ['same' => "<?php\n\nfunction foo()\n{\n    echo 1;\n\n}\n"],
    'PSR2.Methods.MethodDeclaration' => [
        'same' => "<?php\n\nclass A\n{\n    static public function foo()\n    {\n    }\n}\n",
        'differs' => "<?php\n\nclass A\n{\n    public function _foo()\n    {\n    }\n}\n",
    ],
    'Squiz.Classes.ValidClassName' => ['same' => "<?php\n\nclass foo\n{\n}\n\ninterface Foo_Bar\n{\n}\n\ntrait fooBar\n{\n}\n\nenum foo_Bar\n{\n}\n\nclass Good\n{\n}\n"],
    'Squiz.ControlStructures.ControlSignature' => ['same' => "<?php\n\nif(\$a){\n    echo 1;\n}\nelse {\n    echo 2;\n}\n"],
    'Squiz.ControlStructures.ForEachLoopDeclaration' => ['same' => "<?php\n\nforeach (\$a  as  \$b=>\$c) {\n    echo 1;\n}\n"],
    'Squiz.ControlStructures.ForLoopDeclaration' => ['same' => "<?php\n\nfor (\$i = 0 ;\$i < 1;  \$i++) {\n    echo 1;\n}\n"],
    'Squiz.ControlStructures.LowercaseDeclaration' => ['same' => "<?php\n\nIf (\$a) {\n    echo 1;\n} Else {\n    echo 2;\n}\n"],
    'Squiz.Functions.FunctionDeclaration' => ['same' => "<?php\n\nclass A\n{\n    public  function  foo()\n    {\n    }\n}\n"],
    'Squiz.Functions.FunctionDeclarationArgumentSpacing' => ['same' => "<?php\n\nfunction foo( \$a=1,\$b  = 2 , ... \$c )\n{\n}\n"],
    'Squiz.Functions.LowercaseFunctionKeywords' => ['same' => "<?php\n\nclass A\n{\n    PUBLIC Function foo()\n    {\n    }\n}\n"],
    'Squiz.Functions.MultiLineFunctionDeclaration' => [
        'same' => "<?php\n\nfunction foo(\$a) {\n}\n\nfunction bar(\n    \$a, \$b\n)\n{\n}\n",
        'differs' => "<?php\n\n\$f = function (\n    \$a,\n    \$b\n) use (\$c, \$d) {\n    return \$c + \$d;\n};\n",
    ],
    'Squiz.Scope.MethodScope' => ['differs' => "<?php\n\nclass A\n{\n    function foo()\n    {\n    }\n}\n"],
    'Squiz.WhiteSpace.CastSpacing' => ['differs' => "<?php\n\n\$a = ( int ) \$b;\n"],
    'Squiz.WhiteSpace.ControlStructureSpacing' => ['same' => "<?php\n\nif (\$a) {\n\n    echo 1;\n\n}\n"],
    'Squiz.WhiteSpace.ScopeClosingBrace' => [
        'same' => "<?php\n\n\$f = function () {};\nif (\$a) {\n    echo 1; }\n",
        'differs' => "<div>\n  <?php if (\$a) { ?>\n<p></p>\n      <?php } ?>\n</div>\n",
    ],
    'Squiz.WhiteSpace.ScopeKeywordSpacing' => ['same' => "<?php\n\nclass A\n{\n    public  static   function foo()\n    {\n    }\n}\n"],
    'Squiz.WhiteSpace.SuperfluousWhitespace' => ['same' => "<?php\n\n\$a = 1;   \n\$b = 2;\n"],

    // The other built-in sniffs Mago takes over.
    'Generic.Arrays.DisallowLongArraySyntax' => ['same' => "<?php\n\n\$a = array(1);\n\$b = [1];\n"],
    'Generic.Arrays.DisallowShortArraySyntax' => [
        'same' => "<?php\n\n\$a = array(1);\n\$b = [1];\n",
        'differs' => "<?php\n\nforeach (\$a as \$b => [\$c]) {\n    echo \$c;\n}\n",
    ],
    'Generic.Files.EndFileNewline' => ['same' => "<?php\n\n\$a = 1;"],
    'Generic.Files.OneObjectStructurePerFile' => ['same' => "<?php\n\nclass A\n{\n}\n\ninterface B\n{\n}\n"],
    'Generic.Formatting.SpaceAfterCast' => ['same' => "<?php\n\n\$a = (int)\$b;\n"],
    'Generic.Formatting.SpaceAfterNot' => ['same' => "<?php\n\n\$a = !\$b;\n"],
    'Generic.Formatting.SpaceBeforeCast' => [
        'same' => "<?php\n\n\$a =(int) \$b;\n",
        'differs' => "<?php\n\nfoo((int) \$a);\n",
    ],
    'Generic.PHP.BacktickOperator' => ['same' => "<?php\n\n\$a = `ls`;\n"],
    'Generic.PHP.DisallowRequestSuperglobal' => ['same' => "<?php\n\n\$a = \$_REQUEST['a'];\n\$b = \$_GET['b'];\n"],
    'Generic.PHP.DiscourageGoto' => ['same' => "<?php\n\ngoto end;\n\$a = 1;\nend:\n\$b = 2;\n"],
    'Generic.PHP.ForbiddenFunctions' => ['same' => "<?php\n\n\$a = sizeof(\$b);\n\$c = count(\$b);\n"],
    'Generic.PHP.NoSilencedErrors' => ['same' => "<?php\n\n\$a = @foo();\n"],
    'Generic.PHP.UpperCaseConstant' => ['same' => "<?php\n\n\$a = true;\n\$b = Null;\n"],
    'Generic.WhiteSpace.HereNowdocIdentifierSpacing' => ['same' => "<?php\n\n\$a = <<< EOT\nfoo\nEOT;\n"],
    'Generic.WhiteSpace.LanguageConstructSpacing' => ['same' => "<?php\n\necho  1;\nrequire'a.php';\n"],
    'PEAR.Commenting.InlineComment' => ['same' => "<?php\n\n# One\n// Two\n\$a = 1; # Three\n"],
    'PEAR.Formatting.MultiLineAssignment' => ['same' => "<?php\n\n\$a =\n    foo();\n"],
    'PEAR.WhiteSpace.ObjectOperatorIndent' => ['same' => "<?php\n\n\$a\n->foo()\n        ->bar();\n"],
    'Squiz.Arrays.ArrayBracketSpacing' => ['same' => "<?php\n\n\$a [ 'b' ] = 1;\n"],
    'Squiz.Classes.LowercaseClassKeywords' => ['same' => "<?php\n\nFinal Class A Extends B\n{\n}\n"],
    'Squiz.PHP.DiscouragedFunctions' => ['same' => "<?php\n\nvar_dump(\$a);\nfoo(\$a);\n"],
    'Squiz.PHP.Eval' => ['same' => "<?php\n\neval('\$a = 1;');\n"],
    'Squiz.Strings.EchoedStrings' => ['same' => "<?php\n\necho('a');\n"],
    'Squiz.WhiteSpace.FunctionOpeningBraceSpace' => ['same' => "<?php\n\nfunction foo()\n{\n\n    echo 1;\n}\n"],
    'Squiz.WhiteSpace.LogicalOperatorSpacing' => ['same' => "<?php\n\n\$a = \$b&&\$c  || \$d;\n"],
    'Squiz.WhiteSpace.ObjectOperatorSpacing' => ['same' => "<?php\n\n\$a -> b();\n"],
    'Squiz.WhiteSpace.SemicolonSpacing' => ['same' => "<?php\n\n\$a = 1 ;\n"],
    'Zend.Files.ClosingTag' => ['same' => "<?php\n\n\$a = 1;\n?>\n"],

    // slevomat/coding-standard.
    'SlevomatCodingStandard.Arrays.ArrayAccess' => ['same' => "<?php\n\n\$a ['b'] ['c'];\n"],
    'SlevomatCodingStandard.Arrays.MultiLineArrayEndBracketPlacement' => ['same' => "<?php\n\n\$a = [[\n    1,\n    2,\n],\n];\n"],
    'SlevomatCodingStandard.Arrays.SingleLineArrayWhitespace' => ['same' => "<?php\n\n\$a = [ 1,2 , 3 ];\n"],
    'SlevomatCodingStandard.Arrays.TrailingArrayComma' => ['same' => "<?php\n\n\$a = [\n    1,\n    2\n];\n"],
    'SlevomatCodingStandard.Attributes.AttributeAndTargetSpacing' => [
        'same' => "<?php\n\n#[A]\n\nclass B\n{\n}\n",
        'differs' => "<?php\n\nfunction foo(#[A] \$a)\n{\n}\n",
    ],
    'SlevomatCodingStandard.Attributes.DisallowMultipleAttributesPerLine' => ['same' => "<?php\n\n#[A] #[B]\nclass C\n{\n}\n"],
    'SlevomatCodingStandard.Classes.BackedEnumTypeSpacing' => ['same' => "<?php\n\nenum A :string\n{\n}\n"],
    'SlevomatCodingStandard.Classes.ClassKeywordOrder' => ['same' => "<?php\n\nreadonly final class A\n{\n}\n"],
    'SlevomatCodingStandard.Classes.ClassMemberSpacing' => ['same' => "<?php\n\nclass A\n{\n    public const B = 1;\n    public \$c;\n    public function d()\n    {\n    }\n}\n"],
    'SlevomatCodingStandard.Classes.EmptyLinesAroundClassBraces' => [
        'same' => "<?php\n\nclass A\n{\n    public \$b;\n}\n",
        'differs' => "<?php\n\nclass A\n{\n}\n",
    ],
    'SlevomatCodingStandard.Classes.MethodSpacing' => ['same' => "<?php\n\nclass A\n{\n    public function b()\n    {\n    }\n    public function c()\n    {\n    }\n}\n"],
    'SlevomatCodingStandard.Classes.PropertyDeclaration' => ['same' => "<?php\n\nclass A\n{\n    static public  ? int \$b;\n}\n"],
    'SlevomatCodingStandard.Classes.UselessLateStaticBinding' => ['same' => "<?php\n\nfinal class A\n{\n    public static function b()\n    {\n        return static::c();\n    }\n\n    public static function c()\n    {\n        return self::d();\n    }\n}\n"],
    'SlevomatCodingStandard.Commenting.EmptyComment' => ['same' => "<?php\n\n/* */\n\$a = 1;\n/** */\n\$b = 2;\n// Good\n"],
    'SlevomatCodingStandard.ControlStructures.DisallowContinueWithoutIntegerOperandInSwitch' => ['same' => "<?php\n\nforeach (\$a as \$b) {\n    switch (\$b) {\n        case 1:\n            continue;\n    }\n}\n"],
    'SlevomatCodingStandard.ControlStructures.DisallowEmpty' => ['same' => "<?php\n\n\$a = empty(\$b);\n"],
    'SlevomatCodingStandard.ControlStructures.DisallowShortTernaryOperator' => ['same' => "<?php\n\n\$a = \$b ?: 1;\n\$c = \$b ? 1 : 2;\n"],
    'SlevomatCodingStandard.ControlStructures.DisallowTrailingMultiLineTernaryOperator' => ['same' => "<?php\n\n\$a = \$b ?\n    1 :\n    2;\n"],
    'SlevomatCodingStandard.ControlStructures.NewWithParentheses' => ['same' => "<?php\n\n\$a = new Foo;\n"],
    'SlevomatCodingStandard.ControlStructures.NewWithoutParentheses' => ['same' => "<?php\n\n\$a = new Foo();\n"],
    'SlevomatCodingStandard.ControlStructures.RequireNullCoalesceEqualOperator' => ['same' => "<?php\n\n\$a = \$a ?? 1;\n\$b = \$a ?? 1;\n"],
    'SlevomatCodingStandard.Functions.ArrowFunctionDeclaration' => ['same' => "<?php\n\n\$a = fn(\$b)=>\$b;\n"],
    'SlevomatCodingStandard.Functions.DisallowTrailingCommaInCall' => ['same' => "<?php\n\nfoo(\n    \$a,\n    \$b,\n);\n"],
    'SlevomatCodingStandard.Functions.DisallowTrailingCommaInClosureUse' => ['same' => "<?php\n\n\$f = function () use (\n    \$a,\n    \$b,\n) {\n    return \$a . \$b;\n};\n"],
    'SlevomatCodingStandard.Functions.DisallowTrailingCommaInDeclaration' => ['same' => "<?php\n\nfunction foo(\n    \$a,\n    \$b,\n) {\n}\n"],
    'SlevomatCodingStandard.Functions.NamedArgumentSpacing' => ['same' => "<?php\n\nfoo(a :1);\n"],
    'SlevomatCodingStandard.Functions.RequireTrailingCommaInCall' => ['same' => "<?php\n\nfoo(\n    \$a,\n    \$b\n);\n"],
    'SlevomatCodingStandard.Functions.RequireTrailingCommaInClosureUse' => ['same' => "<?php\n\n\$f = function () use (\n    \$a,\n    \$b\n) {\n    return \$a . \$b;\n};\n"],
    'SlevomatCodingStandard.Functions.RequireTrailingCommaInDeclaration' => ['same' => "<?php\n\nfunction foo(\n    \$a,\n    \$b\n) {\n}\n"],
    'SlevomatCodingStandard.Functions.StrictCall' => ['same' => "<?php\n\nin_array(1, \$a);\nin_array(1, \$a, true);\n"],
    'SlevomatCodingStandard.Namespaces.DisallowGroupUse' => ['same' => "<?php\n\nnamespace App;\n\nuse Foo\\{A, B};\n\nnew A(new B());\n"],
    'SlevomatCodingStandard.Namespaces.MultipleUsesPerLine' => ['same' => "<?php\n\nnamespace App;\n\nuse Foo\\A, Foo\\B;\n\nnew A(new B());\n"],
    'SlevomatCodingStandard.Namespaces.UseDoesNotStartWithBackslash' => ['differs' => "<?php\n\nnamespace App;\n\nuse \\Foo\\Bar;\n\nnew Bar();\n"],
    'SlevomatCodingStandard.Namespaces.UselessAlias' => ['differs' => "<?php\n\nnamespace App;\n\nuse Foo\\Bar as Bar;\n\nnew Bar();\n"],
    'SlevomatCodingStandard.Operators.DisallowEqualOperators' => ['same' => "<?php\n\n\$a = \$b == 1;\n\$c = \$b != 1;\n\$d = \$b === 1;\n"],
    'SlevomatCodingStandard.Operators.NegationOperatorSpacing' => ['same' => "<?php\n\n\$a = - \$b;\n"],
    'SlevomatCodingStandard.Operators.RequireCombinedAssignmentOperator' => ['same' => "<?php\n\n\$a = \$a + 1;\n\$b = \$a + 1;\n"],
    'SlevomatCodingStandard.Operators.SpreadOperatorSpacing' => ['same' => "<?php\n\nfoo(... \$a);\n"],
    'SlevomatCodingStandard.PHP.ReferenceSpacing' => ['same' => "<?php\n\n\$a = & \$b;\n"],
    'SlevomatCodingStandard.PHP.UselessSemicolon' => ['same' => "<?php\n\n\$a = 1;;\n"],
    'SlevomatCodingStandard.TypeHints.NullableTypeForNullDefaultValue' => ['same' => "<?php\n\nfunction foo(int \$a = null, ?int \$b = null)\n{\n}\n"],
    'SlevomatCodingStandard.TypeHints.ParameterTypeHintSpacing' => ['same' => "<?php\n\nfunction foo(? int  \$a)\n{\n}\n"],
    'SlevomatCodingStandard.TypeHints.ReturnTypeHintSpacing' => ['same' => "<?php\n\nfunction foo() :  ? int\n{\n    return 1;\n}\n"],
    'SlevomatCodingStandard.Variables.DisallowVariableVariable' => ['same' => "<?php\n\n\$a = \$\$b;\n"],
];
