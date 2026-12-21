<?php

declare(strict_types=1);

namespace MagoMigrate\CsFixer;

use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * PHP-CS-Fixer fixer → `mago fmt` settings, or a `mago lint` rule whose fix changes the same code.
 *
 * Mago's formatter prints the whole file: what a fixer normalises, it does too, has a setting
 * for, or prints its own way. A status of Equivalent is a claim the tests check on PHP-CS-Fixer's
 * own code samples (tests/CsFixer/SampleParityTest.php): on every sample the fixer changes, Mago
 * reaches the same code whether the fixer ran first or not, and leaves the fixer nothing to do.
 */
final class CsFixerMapping
{
    private const array ENABLED = ['enabled' => true, 'level' => 'Error'];

    /** Fixers whose work Mago's formatter always does. */
    private const array FORMATTED = [
        'align_multiline_comment', 'attribute_block_no_spaces', 'blank_line_after_namespace',
        'blank_line_after_opening_tag', 'blank_line_between_import_groups', 'compact_nullable_type_declaration',
        'declare_parentheses', 'include', 'linebreak_after_opening_tag', 'lowercase_cast', 'lowercase_keywords',
        'lowercase_static_reference', 'method_chaining_indentation',
        'native_type_declaration_casing', 'no_blank_lines_after_class_opening',
        'no_leading_namespace_whitespace', 'no_multiple_statements_per_line',
        'no_singleline_whitespace_before_semicolons', 'no_space_around_double_colon', 'no_spaces_after_function_name',
        'no_spaces_around_offset', 'no_trailing_comma_in_singleline', 'no_trailing_whitespace',
        'no_trailing_whitespace_in_comment', 'no_whitespace_before_comma_in_array',
        'no_whitespace_in_blank_line', 'no_whitespace_in_empty_array', 'normalize_index_brace',
        'object_operator_without_whitespace', 'phpdoc_indent', 'single_blank_line_at_eof', 'single_import_per_statement',
        'single_line_after_imports',
        'single_trait_insert_per_statement', 'switch_case_space', 'ternary_operator_spaces', 'trim_array_spaces',
        'type_declaration_spaces', 'unary_operator_spaces', 'whitespace_after_comma_in_array',
    ];

    /** Fixer → the Mago lint rule whose fix does the same. */
    private const array LINTED = [
        'assign_null_coalescing_to_coalesce_equal' => 'use-compound-assignment',
        'combine_consecutive_issets' => 'combine-consecutive-issets',
        'explicit_string_variable' => 'braced-string-interpolation',
        'full_opening_tag' => 'no-short-opening-tag',
        'is_null' => 'no-is-null',
        'long_to_shorthand_operator' => 'use-compound-assignment',
        'no_binary_string' => 'no-redundant-binary-string-prefix',
        'no_empty_comment' => 'no-empty-comment',
        'no_empty_phpdoc' => 'no-empty-comment',
        'no_null_property_initialization' => 'no-null-property-init',
        'no_redundant_readonly_property' => 'no-redundant-readonly',
        'no_short_bool_cast' => 'no-short-bool-cast',
        'no_superfluous_elseif' => 'no-redundant-else',
        'no_useless_else' => 'no-redundant-else',
        'octal_notation' => 'explicit-octal',
        'protected_to_private' => 'no-protected-in-final',
        'self_accessor' => 'prefer-self',
        'short_scalar_cast' => 'deprecated-cast',
        'simple_to_complex_string_variable' => 'braced-string-interpolation',
        'switch_case_semicolon_to_colon' => 'deprecated-switch-semicolon',
        'switch_continue_to_break' => 'switch-continue-to-break',
        'use_arrow_functions' => 'prefer-arrow-function',
    ];

    /** Lint rules whose fix Mago only applies with `--potentially-unsafe`. */
    public const array POTENTIALLY_UNSAFE_FIXES = ['no-alias-function', 'prefer-arrow-function'];

    /** The note of a fixer whose Mago rule reports the code without fixing it; the tests check it reports. */
    public const string REPORTED = 'Mago reports it but does not fix it: `mago lint` fails until you do.';

    /** A setting that only a Mago built from the marilenaRM/mago fork knows: a released Mago refuses the configuration. */
    public const string FORK_ONLY = 'Needs a Mago built from the marilenaRM/mago fork (branch `feat/formatter-prefer-elseif`): a released Mago refuses `prefer-elseif` and stops.';

    /** no_extra_blank_lines tokens Mago leaves a blank line after or before, as written. */
    private const array KEPT_BLANK_LINES = ['break', 'case', 'default', 'switch'];

    public function translate(string $fixer, Rules $rules): Translation
    {
        if (isset(self::LINTED[$fixer])) {
            return $this->lint($fixer, Status::Equivalent, self::LINTED[$fixer]);
        }

        if (\in_array($fixer, self::FORMATTED, true)) {
            return $this->format($fixer, Status::Equivalent, []);
        }

        $options = $rules->fixers[$fixer] ?? [];

        return match ($fixer) {
            'indentation_type' => $this->format($fixer, Status::Equivalent, str_contains($rules->indent, "\t")
                ? ['use-tabs' => true]
                : ['use-tabs' => false, 'tab-width' => \strlen($rules->indent)]),
            'line_ending' => $this->format($fixer, Status::Equivalent, ['end-of-line' => match ($rules->lineEnding) {
                "\r\n" => 'crlf',
                "\r" => 'cr',
                default => 'lf',
            }]),
            'no_multiline_whitespace_around_double_arrow' => $this->format($fixer, Status::Approximate, [], 'Mago breaks the line after `=>` when the value is a long binary expression.'),
            'multiline_whitespace_before_semicolons' => $this->format($fixer, Status::Equivalent, [
                'method-chain-semicolon-on-next-line' => 'new_line_for_chained_calls' === $options['strategy'],
            ]),
            'array_indentation' => $this->format($fixer, Status::Approximate, [], 'After `=>`, Mago breaks the line before an array added to another one, and indents it one more level.'),
            'no_unneeded_control_parentheses' => $this->format($fixer, Status::Approximate, [], 'Mago wraps a `return` value or an arrow function body it prints over several lines in parentheses.'),
            'method_argument_space' => $this->format(
                $fixer,
                $this->status('ensure_fully_multiline' !== $options['on_multiline']),
                [],
                ...$this->note('ensure_fully_multiline' === $options['on_multiline'], 'Mago keeps a list broken after its opening parenthesis as written, and joins one broken after an argument, where PHP-CS-Fixer puts every argument on its own line. PHP-CS-Fixer accepts both.'),
            ),
            'single_space_around_construct' => $this->format($fixer, Status::Approximate, [], 'Mago breaks the line after `echo` before a value it prints over several lines.'),
            'single_line_throw' => $this->format($fixer, Status::Approximate, [], 'Mago keeps a method chain broken over lines inside a `throw`, as written.'),
            'no_closing_tag' => $this->format($fixer, Status::Equivalent, ['remove-trailing-close-tag' => true]),
            'trailing_comma_in_multiline' => $this->format(
                $fixer,
                $this->status([] === array_diff(['arguments', 'arrays', 'match', 'parameters'], $this->strings($options['elements']))),
                ['trailing-comma' => true],
                ...$this->note([] !== array_diff(['arguments', 'arrays', 'match', 'parameters'], $this->strings($options['elements'])), 'Mago adds the comma to every multi-line array, argument and parameter list, and `match`.'),
            ),
            'single_line_empty_body' => $this->format($fixer, Status::Equivalent, [
                'inline-empty-classlike-braces' => true,
                'inline-empty-function-braces' => true,
                'inline-empty-method-braces' => true,
                'inline-empty-constructor-braces' => true,
                'inline-empty-closure-braces' => true,
                'inline-empty-anonymous-class-braces' => true,
            ]),
            'multiline_promoted_properties' => $this->format(
                $fixer,
                $this->status(1 === $options['minimum_number_of_parameters']),
                ['break-promoted-properties-list' => true],
                ...$this->note(1 !== $options['minimum_number_of_parameters'], 'Mago breaks every parameter list with a promoted property, whatever their number.'),
            ),
            'not_operator_with_successor_space' => $this->format($fixer, Status::Equivalent, ['space-after-logical-not-unary-prefix-operator' => true]),
            'single_quote' => $this->format(
                $fixer,
                $this->status(true !== $options['strings_containing_single_quote_chars']),
                ['single-quote' => true],
                ...$this->note(true === $options['strings_containing_single_quote_chars'], 'Mago keeps double quotes around a string holding a single quote.'),
            ),
            'concat_space' => $this->format($fixer, Status::Equivalent, ['space-around-concatenation-binary-operator' => 'one' === $options['spacing']]),
            'cast_spaces' => $this->format(
                $fixer,
                Status::Approximate,
                ['space-after-cast-unary-prefix-operators' => 'single' === $options['space']],
                'Mago keeps spaces inside a cast\'s parentheses: `( string ) $a`.',
            ),
            'constant_case' => $this->format($fixer, Status::Equivalent, ['uppercase-literal-keyword' => 'upper' === $options['case']]),
            'elseif' => $this->format($fixer, Status::Equivalent, ['prefer-elseif' => true], self::FORK_ONLY),
            'control_structure_continuation_position' => $this->format($fixer, Status::Equivalent, ['following-clause-on-newline' => 'next_line' === $options['position']]),
            'function_declaration' => $this->format($fixer, Status::Approximate, [
                'space-before-closure-parameter-list-parenthesis' => 'one' === $options['closure_function_spacing'],
                'space-before-arrow-function-parameter-list-parenthesis' => 'one' === $options['closure_fn_spacing'],
            ], 'Mago puts spaces around a comment alone in a parameter list: `innerText( /* bool $normalize */ )`.'),
            'operator_linebreak' => $this->format($fixer, Status::Equivalent, ['line-before-binary-operator' => 'beginning' === $options['position']]),
            'attribute_empty_parentheses' => $this->format($fixer, Status::Equivalent, ['parentheses-in-attribute' => true === $options['use_parentheses']]),
            'declare_equal_normalize' => $this->format(
                $fixer,
                $this->status('none' === $options['space']),
                [],
                ...$this->note('none' !== $options['space'], 'Mago prints `declare(ticks=1)` without spaces.'),
            ),
            'return_type_declaration' => $this->format(
                $fixer,
                $this->status('none' === $options['space_before']),
                [],
                ...$this->note('none' !== $options['space_before'], 'Mago prints no space before a return type\'s colon.'),
            ),
            'spaces_inside_parentheses' => $this->format(
                $fixer,
                $this->status('none' === $options['space']),
                ['space-within-grouping-parenthesis' => false],
                ...$this->note('none' !== $options['space'], 'Mago prints no space inside parentheses.'),
            ),
            'types_spaces' => $this->format(
                $fixer,
                $this->status('none' === $options['space']),
                [],
                ...$this->note('none' !== $options['space'], 'Mago prints no space around a union type\'s `|`.'),
            ),
            'space_after_semicolon' => $this->format(
                $fixer,
                $this->status(true === $options['remove_in_empty_for_expressions']),
                [],
                ...$this->note(true !== $options['remove_in_empty_for_expressions'], 'Mago prints an empty `for` expression as `for (;;`.'),
            ),
            'statement_indentation' => $this->format(
                $fixer,
                $this->status(true !== $options['stick_comment_to_next_continuous_control_statement']),
                [],
                ...$this->note(true === $options['stick_comment_to_next_continuous_control_statement'], 'Mago indents a comment closing an `if` block with the block, not with the next `elseif`.'),
            ),
            'nullable_type_declaration' => $this->format(
                $fixer,
                Status::Equivalent,
                ['null-type-hint' => 'question_mark' === $options['syntax'] ? 'question' : 'null_pipe'],
            ),
            'heredoc_indentation' => $this->format(
                $fixer,
                $this->status('start_plus_one' === $options['indentation']),
                ['indent-heredoc' => 'start_plus_one' === $options['indentation']],
                ...$this->note('start_plus_one' !== $options['indentation'], 'Mago leaves the body of a heredoc as written instead of indenting it as its start.'),
            ),
            'blank_lines_before_namespace' => $this->format(
                $fixer,
                Status::Approximate,
                [],
                'Mago adds no blank line between `<?php` and a comment right before the namespace, and always keeps `namespace` off the `<?php` line.',
            ),
            'new_with_parentheses' => $this->format(
                $fixer,
                Status::Approximate,
                ['parentheses-in-new-expression' => true === $options['named_class']],
                'Mago leaves the parentheses of `new class() {}` as written.',
            ),
            'class_definition' => $this->format(
                $fixer,
                $this->status(true !== $options['space_before_parenthesis'] && true !== $options['inline_constructor_arguments']),
                [],
                ...$this->note(true === $options['space_before_parenthesis'], 'Mago prints `new class() {}` without a space before the parentheses.'),
                ...$this->note(true === $options['inline_constructor_arguments'], 'Mago keeps the arguments of an anonymous class broken over lines, as written.'),
            ),
            'braces_position' => $this->braces($fixer, $options),
            'ordered_imports' => $this->imports($fixer, $options),
            'no_extra_blank_lines' => $this->format(
                $fixer,
                $this->status([] === array_intersect($this->strings($options['tokens']), self::KEPT_BLANK_LINES)),
                [],
                ...$this->note([] !== array_intersect($this->strings($options['tokens']), self::KEPT_BLANK_LINES), 'Mago keeps one blank line after `break` and around `switch`, `case` and `default`, as written.'),
            ),
            'blank_line_before_statement' => $this->format(
                $fixer,
                $this->status(['return'] === $this->strings($options['statements'])),
                ['empty-line-before-return' => \in_array('return', $this->strings($options['statements']), true)],
                ...$this->note(['return'] !== $this->strings($options['statements']), 'Mago only adds a blank line before `return`.'),
            ),
            'class_attributes_separation' => $this->separation($fixer, $options),
            'binary_operator_spaces' => $this->operators($fixer, $options),
            'array_syntax' => $this->lint($fixer, Status::Equivalent, 'array-style', ['style' => $options['syntax']]),
            'yoda_style' => $this->lint(
                $fixer,
                $this->status(true === $options['equal'] && true === $options['identical'] && null === $options['less_and_greater'] && false === $options['always_move_variable']),
                'yoda-conditions',
                [],
                ...$this->note(!(true === $options['equal'] && true === $options['identical'] && null === $options['less_and_greater']), 'Mago enforces Yoda style for `==`, `===`, `!=` and `!==` together.'),
                ...$this->note(false !== $options['always_move_variable'], 'Mago does not move a variable compared with another expression than a constant.'),
            ),
            'nullable_type_declaration_for_default_null_value' => true === $options['use_nullable_type_declaration']
                ? $this->lint($fixer, Status::Equivalent, 'explicit-nullable-param')
                : Translation::missing($fixer, 'Mago adds the nullable type; it never removes it.'),
            'no_alias_functions' => $this->lint(
                $fixer,
                $this->status(\in_array('@all', $this->strings($options['sets']), true)),
                'no-alias-function',
                [],
                ...$this->note(!\in_array('@all', $this->strings($options['sets']), true), 'Mago replaces every function alias, as the `@all` set does.'),
            ),
            'no_unused_imports' => $this->lint($fixer, Status::Approximate, 'no-redundant-use', [], 'Mago also removes the import of a global class in the global namespace, such as `use \\DateTime;`.'),
            'no_leading_import_slash', 'no_unneeded_import_alias' => $this->lint(
                $fixer,
                $this->status($rules->has('no_unused_imports')),
                'no-redundant-use',
                [],
                ...$this->note(!$rules->has('no_unused_imports'), 'Mago\'s rule also removes unused imports, as `no_unused_imports` does.'),
            ),
            'return_assignment' => $this->lint(
                $fixer,
                $this->status(true !== $options['skip_named_var_tags']),
                'inline-variable-return',
                [],
                ...$this->note(true === $options['skip_named_var_tags'], 'Mago inlines the variable even under a named `@var` tag.'),
            ),
            'empty_loop_body' => Translation::missing($fixer, 'Mago\'s `no-empty-loop` removes the loop instead.'),
            'increment_style' => 'pre' === $options['style']
                ? $this->lint($fixer, Status::Equivalent, 'prefer-pre-increment')
                : Translation::missing($fixer, 'Mago only prefers pre-increments.'),
            'strict_comparison' => $this->lint($fixer, Status::Approximate, 'identity-comparison', [], self::REPORTED),
            'no_php4_constructor' => $this->lint($fixer, Status::Approximate, 'no-legacy-constructor', [], self::REPORTED),
            'control_structure_braces' => $this->lint($fixer, Status::Approximate, 'block-statement', [], self::REPORTED),
            'no_unneeded_braces' => true === $options['namespaces']
                ? $this->lint($fixer, Status::Approximate, 'no-redundant-block', [], 'Mago reports braces around a block of statements, not around a namespace, and fixes neither.')
                : $this->lint($fixer, Status::Approximate, 'no-redundant-block', [], self::REPORTED),
            'no_unneeded_final_method' => $this->lint($fixer, Status::Approximate, 'no-redundant-final', [], 'Mago keeps `final private` methods in classes that are not final.'),
            'self_static_accessor' => $this->lint($fixer, Status::Approximate, 'redundant-static', [], 'Mago turns `static::` into `self::` in final classes only.'),
            'modernize_strpos' => new Translation($fixer, Status::Approximate, ['str-contains' => self::ENABLED, 'str-starts-with' => self::ENABLED], notes: ['Mago does not rewrite `stripos()`.']),
            'numeric_literal_separator' => $this->lint($fixer, Status::Approximate, 'readable-literal', [], 'Mago groups binary and hexadecimal digits its own way, and only adds separators to long literals without any.'),
            'no_empty_statement' => $this->lint($fixer, Status::Approximate, 'no-noop', [], 'Mago also removes expression statements without effect, such as `2;`.'),
            'declare_strict_types' => 'remove' === $options['strategy']
                ? Translation::missing($fixer, 'Mago never removes `declare(strict_types=1)`.')
                : $this->lint($fixer, Status::Approximate, 'strict-types', [], 'Mago reports a missing `declare(strict_types=1)` but does not add it.'),
            default => Translation::missing($fixer),
        };
    }

    /**
     * @param array<string, bool|int|string> $settings
     */
    private function format(string $fixer, Status $status, array $settings, string ...$notes): Translation
    {
        return new Translation($fixer, $status, notes: array_values($notes), formatterSettings: $settings);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function lint(string $fixer, Status $status, string $rule, array $options = [], string ...$notes): Translation
    {
        /** @var array<string, bool|int|float|string|list<string>> $ruleOptions */
        $ruleOptions = [...self::ENABLED, ...$options];

        return new Translation($fixer, $status, [$rule => $ruleOptions], notes: array_values($notes));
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

    /**
     * @return list<string>
     */
    private function strings(mixed $values): array
    {
        return \is_array($values) ? array_values(array_filter($values, \is_string(...))) : [];
    }

    /**
     * @param array<string, mixed> $options
     */
    private function braces(string $fixer, array $options): Translation
    {
        $style = static fn (mixed $position): string => 'same_line' === $position ? 'same_line' : 'next_line';
        $anonymousClassOnNextLine = 'same_line' !== $options['anonymous_classes_opening_brace'];

        return $this->format(
            $fixer,
            Status::Approximate,
            [
                'classlike-brace-style' => $style($options['classes_opening_brace']),
                'function-brace-style' => $style($options['functions_opening_brace']),
                'method-brace-style' => $style($options['functions_opening_brace']),
                'control-brace-style' => $style($options['control_structures_opening_brace']),
                'closure-brace-style' => $style($options['anonymous_functions_opening_brace']),
            ],
            'Mago leaves the brace of a function on the line of a comment ending its signature.',
            ...$this->note($anonymousClassOnNextLine, 'Mago keeps an anonymous class\'s brace on its line.'),
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    private function imports(string $fixer, array $options): Translation
    {
        $notes = [];
        if (['class', 'function', 'const'] !== $options['imports_order']) {
            $notes[] = 'Mago groups imports as classes, then functions, then constants.';
        }
        if (true === $options['case_sensitive']) {
            $notes[] = 'Mago sorts imports without regard to case.';
        }

        return $this->format($fixer, $this->status([] === $notes), [
            'sort-uses' => match ($options['sort_algorithm']) {
                'alpha' => 'alphanumeric-ascending',
                'length' => 'length-ascending',
                default => 'preserve',
            },
            'separate-use-types' => true,
        ], ...$notes);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function separation(string $fixer, array $options): Translation
    {
        $settings = [];
        $approximate = false;
        $elements = \is_array($options['elements']) ? $options['elements'] : [];
        foreach (['const' => 'empty-line-after-class-like-constant', 'method' => 'empty-line-after-method', 'property' => 'empty-line-after-property', 'trait_import' => 'empty-line-after-trait-use', 'case' => 'empty-line-after-enum-case'] as $element => $setting) {
            if (!isset($elements[$element])) {
                continue;
            }
            $settings[$setting] = 'one' === $elements[$element];
            $approximate = $approximate || 'only_if_meta' === $elements[$element];
        }

        return $this->format($fixer, $this->status(!$approximate), $settings, ...$this->note($approximate, 'Mago has no `only_if_meta`: it separates every element or none.'));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function operators(string $fixer, array $options): Translation
    {
        $single = [null, 'single_space', 'at_least_single_space'];
        $equivalent = \in_array($options['default'], $single, true)
            && [] === array_filter(\is_array($options['operators']) ? $options['operators'] : [], static fn (mixed $spacing): bool => !\in_array($spacing, $single, true));

        return $this->format(
            $fixer,
            $this->status($equivalent),
            ['align-assignment-like' => false, 'array-table-style-alignment' => false],
            ...$this->note(!$equivalent, 'Mago puts one space around binary operators: it neither aligns them nor removes the spaces.'),
        );
    }
}
