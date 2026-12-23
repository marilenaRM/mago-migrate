<?php

declare(strict_types=1);

namespace MagoMigrate\TwigCsFixer;

use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;

/**
 * Twig-CS-Fixer's rules => `mago twig:fmt`, or the `mago twig:lint` rules that report the same code.
 *
 * tests/Fixtures/twig-cs-fixer/samples.php backs every status with a template.
 */
final class TwigCsFixerMapping
{
    /** Twig-CS-Fixer fails on what it reports; most of Mago's Twig rules only warn. */
    private const array ENABLED = ['enabled' => true, 'level' => 'Error'];

    private const string SNAKE_CASE = 'snake_case';

    /** The version of Twig that brought `name: value`. */
    private const string NAMED_ARGUMENTS = '3.12';

    private const string UNKNOWN_TAGS = 'Mago does not look inside the tags it does not know, such as `trans` and `form_theme`.';

    /** Functions Twig compiles to something else than a function call: Twig-CS-Fixer does not see them. */
    private const array COMPILED_FUNCTIONS = ['attribute', 'block', 'parent'];

    /**
     * @param string $twigVersion `[twig.linter] version`
     */
    public function translate(Rule $rule, string $twigVersion): Translation
    {
        $name = $rule->name();

        return match ($name) {
            // Printed by the formatter.
            'BlockNameSpacingRule',
            'OperatorNameSpacingRule',
            'TernaryOperatorSpacingRule',
            'UnaryOperatorSpacingRule' => $this->format($name),
            'DelimiterSpacingRule' => $this->format($name, [
                ...$this->overrides($rule),
                ...(false === ($rule->options['skipIfNewLine'] ?? true) ? ['The configuration also checks a tag broken over several lines; Mago puts it on one line, or indents it.'] : []),
                'Mago does not touch `{## … #}` comments.',
            ]),
            'NamedArgumentSpacingRule' => $this->format($name, ['Mago prints `name = value` where the rule wants `name=value`. Both agree on `name: value`: fix `twig-named-argument-separator` first.']),
            'OperatorSpacingRule' => $this->format($name, [...$this->overrides($rule), 'Mago does not touch an expression inside a string, `"#{a+b}"`, and prints `a.0.b` as `a.0 .b`.']),
            'PunctuationSpacingRule' => $this->format($name, $this->overrides($rule)),

            // Reported by the linter.
            'EndBlockNameRule' => $this->endBlockName($rule),
            'IncludeFunctionRule' => $this->lint($name, 'prefer-include-function', Status::Equivalent, ['Mago reports it, without a fix.']),
            'NamedArgumentSeparatorRule' => version_compare($twigVersion, self::NAMED_ARGUMENTS, '>=')
                ? $this->lint($name, 'named-argument-separator', Status::Approximate, [self::UNKNOWN_TAGS])
                : $this->lint($name, 'named-argument-separator', Status::Approximate, [\sprintf('Mago reports nothing while `[twig.linter] version` is %s: `name: value` needs Twig %s.', $twigVersion, self::NAMED_ARGUMENTS), self::UNKNOWN_TAGS]),
            'SingleQuoteRule' => $this->lint($name, 'single-quotes', Status::Approximate, [
                'Mago leaves a string that holds a `#` or a backslash.',
                ...(false === ($rule->options['skipStringContainingSingleQuote'] ?? true) ? ['The configuration also reports strings that hold an apostrophe; Mago leaves them.'] : []),
                self::UNKNOWN_TAGS,
            ]),
            'MacroArgumentNameRule' => $this->snakeCase($rule, 'macro-argument-name'),
            'NamedArgumentNameRule' => $this->snakeCase($rule, 'named-argument-name'),
            'VariableNameRule' => $this->snakeCase($rule, 'variable-name', ['Mago also checks the names that `import`, `from` and arrow functions bind, and every name of `{% set a, b = … %}`.']),

            'ForbiddenBlockRule' => $this->forbidden($rule, 'blocks', 'disallowed-tags', ['block', 'verbatim'], 'Twig-CS-Fixer does not see `verbatim`, nor the outer `block` tags of a template that extends another; Mago reports them.'),
            'ForbiddenFilterRule' => $this->forbidden($rule, 'filters', 'disallowed-filters', ['escape'], 'Twig-CS-Fixer reports `escape` on every value Twig escapes by itself; Mago where the template writes it.'),
            'ForbiddenFunctionRule' => $this->forbidden($rule, 'functions', 'disallowed-functions', self::COMPILED_FUNCTIONS, 'Twig-CS-Fixer does not see `parent()`, `block()` and `attribute()`; Mago reports them.'),

            // Mago has nothing for these.
            'BlankEOFRule', 'EmptyLinesRule', 'TrailingSpaceRule' => Translation::missing($name, 'Mago never changes the text outside of Twig tags.'),
            'IndentRule' => Translation::missing($name, 'Mago only indents inside a Twig tag, with the width and the character this rule asks for.'),
            'CompactHashRule', 'HashQuoteRule' => Translation::missing($name, 'Mago prints the keys as written.'),
            'TrailingCommaMultiLineRule' => Translation::missing($name, 'Mago neither adds nor removes trailing commas.'),
            'TrailingCommaSingleLineRule' => Translation::missing($name, 'Mago neither adds nor removes trailing commas. When it joins a call written on several lines, its trailing comma stays.'),
            'ValidConstantFunctionRule' => Translation::missing($name, 'Mago does not look PHP constants up from a template.'),
            'DirectoryNameRule', 'FileExtensionRule', 'FileNameRule' => Translation::missing($name, 'Mago has no rule on template file names.'),
            default => Translation::missing($name, 'A rule this version of mago-migrate does not know.'),
        };
    }

    /**
     * Approximate at best: a Symfony template has tags Mago does not know.
     *
     * @param list<string> $notes
     */
    private function format(string $name, array $notes = []): Translation
    {
        return new Translation($name, Status::Approximate, notes: [...$notes, self::UNKNOWN_TAGS]);
    }

    /**
     * @param array<string, mixed> $options
     * @param list<string>         $notes
     */
    private function lint(string $name, string $magoRule, Status $status, array $notes = [], array $options = []): Translation
    {
        /** @var array<string, bool|string|list<string>> $options */
        $options = [...self::ENABLED, ...$options];

        return new Translation($name, $status, ['twig-'.$magoRule => $options], notes: $notes);
    }

    /**
     * @return list<string>
     */
    private function overrides(Rule $rule): array
    {
        $overrides = [];
        foreach (['before', 'after'] as $side) {
            $spaces = $rule->options[$side] ?? [];
            foreach (\is_array($spaces) ? $spaces : [] as $token => $count) {
                // null: the rule leaves this one alone.
                if (\is_int($count)) {
                    $overrides[] = \sprintf('%d %s `%s`', $count, $side, $token);
                }
            }
        }

        return [] === $overrides ? [] : [\sprintf('The configuration sets its own number of spaces, %s; Mago has no setting for them and prints the Twig coding standard\'s.', implode(', ', $overrides))];
    }

    private function endBlockName(Rule $rule): Translation
    {
        $name = $rule->name();
        $blocks = $this->strings($rule, 'blocks');
        $ignored = array_diff(['block', 'macro'], $blocks);
        $others = array_diff($blocks, ['block', 'macro']);
        if ([] === array_intersect($blocks, ['block', 'macro'])) {
            return Translation::missing($name, 'Mago only checks `endblock` and `endmacro`.');
        }

        $notes = [];
        if ([] !== $ignored) {
            $notes[] = \sprintf('The configuration leaves `end%s` out; Mago checks it too.', implode('`, `end', $ignored));
        }
        if ([] !== $others) {
            $notes[] = \sprintf('Mago does not check `end%s`.', implode('`, `end', $others));
        }

        return $this->lint($name, 'end-block-name', [] === $notes ? Status::Equivalent : Status::Approximate, $notes);
    }

    /**
     * @param list<string> $notes
     */
    private function snakeCase(Rule $rule, string $magoRule, array $notes = []): Translation
    {
        $case = $rule->options['case'] ?? self::SNAKE_CASE;
        if (self::SNAKE_CASE !== $case) {
            return Translation::missing($rule->name(), \sprintf('The configuration asks for %s; Mago only checks snake_case.', \is_string($case) ? $case : 'another case'));
        }

        $prefix = $rule->options['optionalPrefix'] ?? '';
        if (\is_string($prefix) && '' !== $prefix && '_' !== $prefix) {
            $notes[] = \sprintf('The configuration accepts the prefix `%s` before a name; Mago checks it with the name.', $prefix);
        }

        return $this->lint($rule->name(), $magoRule, Status::Approximate, [
            '_' === $prefix ? 'Mago accepts `name_`.' : 'Mago accepts `_name` and `name_`.',
            ...$notes,
        ]);
    }

    /**
     * @param list<string> $exceptions the names the two tools do not agree on
     */
    private function forbidden(Rule $rule, string $option, string $magoRule, array $exceptions, string $note): Translation
    {
        $names = $this->strings($rule, $option);
        $differs = [] !== array_intersect($names, $exceptions);

        // A tag is reported by its name: Mago need not know it.
        $notes = [...($differs ? [$note] : []), ...('blocks' === $option ? [] : [self::UNKNOWN_TAGS])];

        return $this->lint($rule->name(), $magoRule, [] === $notes ? Status::Equivalent : Status::Approximate, $notes, ['names' => $names]);
    }

    /**
     * @return list<string>
     */
    private function strings(Rule $rule, string $option): array
    {
        $value = $rule->options[$option] ?? [];

        return array_values(array_unique(array_filter(\is_array($value) ? $value : [], \is_string(...))));
    }
}
