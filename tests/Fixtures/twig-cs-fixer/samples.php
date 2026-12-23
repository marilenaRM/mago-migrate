<?php

declare(strict_types=1);

/*
 * Rule, as a configuration creates it => status, and templates it reports.
 *
 * - `same`: Mago does what the rule asks. The rule has nothing left to report once Mago formatted
 *   the template; or, for a lint rule, Mago reports the lines the rule reports.
 * - `differs`: the difference the mapping's note tells about.
 *
 * SampleTest runs Twig-CS-Fixer and Mago on them.
 */

$unknownTag = "{%  trans  with {'%name%':a  is  empty?- 1:b}%}x{%endtrans%}\n";

return [
    // Printed by the formatter.
    'Delimiter\BlockNameSpacingRule()' => ['approximate', [
        'same' => "{%if    a%}{%else  %}{%   endif %}\n{% extends'a.html.twig' %}\n{%- block  title   -%}{%- endblock-%}\n",
        'differs' => $unknownTag,
    ]],
    'Delimiter\DelimiterSpacingRule()' => ['approximate', [
        'same' => "{{a}} {{  b  }} {%if a%}{%-endif-%}\n{#comment#} {#  comment  #} {# #}\n{{\n    a}}\n",
        'differs' => "{## documentation##}\n",
    ]],
    "Delimiter\\DelimiterSpacingRule(['}}' => 0], ['{{' => 0])" => ['approximate', ['differs' => "{{ a }}\n"]],
    'Delimiter\DelimiterSpacingRule(skipIfNewLine: false)' => ['approximate', [
        'same' => "{{\n    a\n}}\n",
        'differs' => "{%\n    trans with {'%name%': a}\n%}x{% endtrans %}\n",
    ]],
    'Function\NamedArgumentSpacingRule()' => ['approximate', [
        'same' => "{{ a(b :1, c:2, d  :  3) }}\n",
        'differs' => "{{ a(b = 1) }}\n",
    ]],
    'Operator\OperatorNameSpacingRule()' => ['approximate', [
        'same' => "{{ a  starts    with  'b' }}{{ a is   not empty }}{{ a not   in b }}\n",
        'differs' => "{% trans with {'%name%': a is   not empty} %}x{% endtrans %}\n",
    ]],
    'Operator\OperatorSpacingRule()' => ['approximate', [
        'same' => "{{ a+b-c*d/e%f//g**h }}{{ a~b }}{{ a==b }}{{ a<=>b }}{{ a??b }}{{ a  and   b }}\n{{ a | upper }}{{ a . b }}{{ 1 .. 10 }}{{ a|map(b=>b.c) }}{% set a=1 %}{% for a  in  b %}{% endfor %}\n{% macro a(b=1) %}{% endmacro %}\n",
        'differs' => "{{ \"a #{b+c}\" }}\n{{ a.0.b }}\n",
    ]],
    "Operator\\OperatorSpacingRule(['~' => 0], ['~' => 0])" => ['approximate', ['differs' => "{{ a ~ b }}\n"]],
    'Operator\TernaryOperatorSpacingRule()' => ['approximate', [
        'same' => "{{ a?b:c }}{{ a  ?  b  :  c }}\n",
        'differs' => $unknownTag,
    ]],
    'Operator\UnaryOperatorSpacingRule()' => ['approximate', [
        'same' => "{{ not   a }}{{ - 2 }}{{ a ? -1 : - 2 }}{{ [... a] }}\n",
        'differs' => $unknownTag,
    ]],
    'Punctuation\PunctuationSpacingRule()' => ['approximate', [
        'same' => "{{ ( a ) }}{{ [ 1 , 2,3 ] }}{{ { 'a' : 'b','c':d } }}{{ a[ 0 ] }}{{ a( 1 ) }}{% set a,b = 1,2 %}\n",
        'differs' => $unknownTag,
    ]],
    "Punctuation\\PunctuationSpacingRule(['}' => 1], ['{' => 1])" => ['approximate', ['differs' => "{{ { a: 1 } }}\n"]],

    // Reported by the linter.
    'Delimiter\EndBlockNameRule()' => ['equivalent', [
        'same' => "{% block a %}\n    {% block b %}{% endblock %}\n    {% block c %}{% endblock c %}\n{% endblock %}\n{% block d 'short' %}\n{% macro e() %}\n{%- endmacro -%}\n",
    ]],
    "Delimiter\\EndBlockNameRule(['block'])" => ['approximate', [
        'same' => "{% block a %}{% endblock %}\n",
        'differs' => "{% block a %}{% endblock %}\n{% macro b() %}{% endmacro %}\n",
    ]],
    "Delimiter\\EndBlockNameRule(['block', 'macro', 'sandbox'])" => ['approximate', ['same' => "{% macro b() %}{% endmacro %}\n"]],
    "Delimiter\\EndBlockNameRule(['sandbox'])" => ['missing', []],
    'Function\IncludeFunctionRule()' => ['equivalent', [
        'same' => "{% include 'a.html.twig' %}\n{%- include b ? 'c' : 'd' with {e: 1} only -%}\n{{ include('f') }}\n{% embed 'g' %}\n    {% block h %}\n        {% include 'i' ignore missing %}\n    {% endblock %}\n{% endembed %}\n",
    ]],
    'Function\NamedArgumentSeparatorRule()' => ['approximate', [
        'differs' => "{% trans with {'%name%': a(b=1)} %}x{% endtrans %}\n",
        'same' => "{{ a(b = 1) }}\n{{ a|b(c=1) }}\n{{ a is b(c=1) }}\n{{ a.b(c=1) }}\n{{ a(b: 1) }}\n{% macro a(b = 1) %}{% endmacro %}\n{{ a(b: (c = 1)) }}\n",
    ]],
    'Function\MacroArgumentNameRule()' => ['approximate', [
        'same' => "{% macro a(\n    fooBar,\n    foo_bar,\n    FooBar = 1,\n    A\n) %}{% endmacro %}\n",
        'differs' => "{% macro a(_foo) %}{% endmacro %}\n",
    ]],
    "Function\\MacroArgumentNameRule('camelCase')" => ['missing', []],
    'Function\NamedArgumentNameRule()' => ['approximate', [
        'same' => "{{ a(fooBar: 1) }}\n{{ a(foo_bar: 1) }}\n{{ a|b(FooBar = 1) }}\n",
        'differs' => "{{ a(_foo: 1) }}\n",
    ]],
    'Literal\SingleQuoteRule()' => ['approximate', [
        'same' => "{{ \"a\" }}\n{{ \"it's\" }}\n{{ \"a #{b}\" }}\n{% include \"a.html.twig\" %}\n{{ {\"a b\": 'c'} }}\n",
        'differs' => "{{ \"a\\\"b\" }}\n{{ \"#main\" }}\n{% trans from \"messages\" %}a{% endtrans %}\n",
    ]],
    'Literal\SingleQuoteRule(false)' => ['approximate', ['differs' => "{{ \"it's\" }}\n"]],
    'Variable\VariableNameRule()' => ['approximate', [
        'same' => "{% set fooBar = 1 %}\n{% set foo_bar = 1 %}\n{% set FOO = 1 %}\n{% for aKey, aValue in b %}{% endfor %}\n{% set fooBaz %}a{% endset %}\n{{ fromTheController }}\n",
        'differs' => "{% set _foo = 1 %}\n{% import 'a' as fooBar %}\n",
    ]],
    "Variable\\VariableNameRule('snake_case', '_')" => ['approximate', [
        'same' => "{% set _foo = 1 %}\n{% set _fooBar = 1 %}\n",
        'differs' => "{% import 'a' as fooBar %}\n",
    ]],
    "Variable\\VariableNameRule('snake_case', 'T')" => ['approximate', ['differs' => "{% set Tfoo = 1 %}\n"]],
    "Variable\\VariableNameRule('camelCase')" => ['missing', []],
    "Node\\ForbiddenBlockRule(['flush', 'embed', 'set', 'macro', 'include', 'extends', 'if'])" => ['equivalent', [
        'same' => "{% extends 'a' %}\n{% block b %}\n    {% flush %}\n    {% set c = 1 %}\n    {% set d %}{% include 'e' %}{% endset %}\n    {% embed 'f' %}\n        {% block g %}\n            {% if h %}\n                {% flush %}\n            {% endif %}\n        {% endblock %}\n    {% endembed %}\n{% endblock %}\n{% macro i() %}{% endmacro %}\n",
    ]],
    "Node\\ForbiddenBlockRule(['block'])" => ['approximate', [
        'same' => "{% block a %}{% endblock %}\n",
        'differs' => "{% extends 'a' %}\n{% block b %}{% endblock %}\n",
    ]],
    "Node\\ForbiddenBlockRule(['verbatim'])" => ['approximate', ['differs' => "{% verbatim %}a{% endverbatim %}\n"]],
    "Node\\ForbiddenFilterRule(['raw', 'e', 'default', 'map', 'spaceless'])" => ['approximate', [
        'same' => "{{ a|raw }}\n{{ a|e }}\n{{ a|default('b')|raw }}\n{{ a\n    |upper\n    |raw }}\n{% apply raw %}a{% endapply %}\n{% set a = b|map(c => c|raw) %}\n{% if a|default %}{% endif %}\n",
        'differs' => "{% trans with {'%name%': a|raw} %}x{% endtrans %}\n",
    ]],
    "Node\\ForbiddenFilterRule(['escape'])" => ['approximate', [
        'same' => "{{ a|escape }}\n",
        'differs' => "{{ a }}\n",
    ]],
    "Node\\ForbiddenFunctionRule(['source', 'dump', 'include', 'constant', 'path'])" => ['approximate', [
        'same' => "{{ source('a') }}\n{{ include(\n    'b'\n) }}\n{{ constant('PHP_INT_MAX') }}\n{{ path('a')|upper }}\n{{ a.source('b') }}\n{% embed 'f' %}{% block a %}{{ dump(b) }}{% endblock %}{% endembed %}\n",
        'differs' => "{% form_theme a with {b: path('c')} %}\n",
    ]],
    "Node\\ForbiddenFunctionRule(['parent'])" => ['approximate', ['differs' => "{% extends 'a' %}\n{% block b %}{{ parent() }}{% endblock %}\n"]],
    "Node\\ForbiddenFunctionRule(['block'])" => ['approximate', ['differs' => "{% block b %}{% endblock %}\n{{ block('b') }}\n"]],
    "Node\\ForbiddenFunctionRule(['attribute'])" => ['approximate', ['differs' => "{{ attribute(a, b) }}\n"]],

    // Mago has nothing for them.
    'File\DirectoryNameRule()' => ['missing', []],
    'File\FileExtensionRule()' => ['missing', []],
    'File\FileNameRule()' => ['missing', []],
    'Literal\CompactHashRule()' => ['missing', []],
    'Literal\HashQuoteRule()' => ['missing', []],
    'Node\ValidConstantFunctionRule()' => ['missing', []],
    'Punctuation\TrailingCommaMultiLineRule()' => ['missing', []],
    'Punctuation\TrailingCommaSingleLineRule()' => ['missing', []],
    'Whitespace\BlankEOFRule()' => ['missing', []],
    'Whitespace\EmptyLinesRule()' => ['missing', []],
    'Whitespace\IndentRule()' => ['missing', []],
    'Whitespace\TrailingSpaceRule()' => ['missing', []],
];
