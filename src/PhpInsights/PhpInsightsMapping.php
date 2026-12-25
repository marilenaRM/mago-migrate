<?php

declare(strict_types=1);

namespace MagoMigrate\PhpInsights;

use MagoMigrate\CsFixer\CsFixerMapping;
use MagoMigrate\CsFixer\Rules;
use MagoMigrate\Extension\PhpInsightsExtension;
use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Phpcs\PhpcsMapping;
use MagoMigrate\Phpcs\Ruleset;

/**
 * Sniffs and fixers go through the PHP_CodeSniffer and PHP-CS-Fixer mappings; PHP Insights' own
 * checks are translated here.
 */
final readonly class PhpInsightsMapping
{
    /** PHP Insights has no warnings: some of Mago's rules default to that, which does not fail a build. */
    private const array ERROR = ['enabled' => true, 'level' => 'Error'];

    public function __construct(
        private PhpcsMapping $sniffs = new PhpcsMapping(),
        private CsFixerMapping $fixers = new CsFixerMapping(),
    ) {
    }

    /**
     * @param Ruleset $ruleset the configuration's sniffs
     * @param Rules   $rules   its fixers
     *
     * @return Translation|null null for a check of the project's own
     */
    public function translate(Insight $insight, Ruleset $ruleset, Rules $rules): ?Translation
    {
        return match (true) {
            null !== $insight->sniff => $this->sniffs->translate($insight->sniff, $ruleset),
            $insight->isFixer() => $this->fixer($insight, $rules),
            default => $this->own($insight),
        };
    }

    private function fixer(Insight $insight, Rules $rules): Translation
    {
        $translations = array_map(fn (string $fixer): Translation => $this->fixers->translate($fixer, $rules), array_keys($insight->fixers));
        $statuses = array_unique(array_map(static fn (Translation $translation): Status => $translation->status, $translations), \SORT_REGULAR);

        $several = \count($translations) > 1;
        $notes = $several ? ['PHP-CS-Fixer split it into '.implode(', ', array_keys($insight->fixers)).'.'] : [];
        $lintRules = [];
        $settings = [];
        foreach ($translations as $translation) {
            $lintRules = [...$lintRules, ...$translation->lintRules];
            $settings += $translation->formatterSettings;
            foreach ($translation->notes as $note) {
                $notes[] = $several ? $translation->sourceRule.': '.$note : $note;
            }
            if ($several && Status::Missing === $translation->status) {
                $notes[] = $translation->sourceRule.' has no Mago counterpart.';
            }
        }

        return new Translation($insight->name, 1 === \count($statuses) ? $statuses[0] : Status::Approximate, $lintRules, notes: $notes, formatterSettings: $settings);
    }

    private function own(Insight $insight): ?Translation
    {
        $name = $insight->name;

        return match ($name) {
            'CyclomaticComplexityIsHigh' => new Translation($name, Status::Approximate, ['cyclomatic-complexity' => [...self::ERROR, 'threshold' => $this->threshold($insight, 'maxComplexity')]], notes: ['PHP Insights also counts the `?` of nullable properties, Mago `??`.']),
            'MethodCyclomaticComplexityIsHigh' => new Translation($name, Status::Approximate, ['cyclomatic-complexity' => [...self::ERROR, 'method-threshold' => $this->threshold($insight, 'maxMethodComplexity')]], notes: ['Mago also counts `??`, and checks closures on their own.']),
            'ClassMethodAverageCyclomaticComplexityIsHigh' => Translation::missing($name, 'Mago has no average: `method-threshold` of `cyclomatic-complexity` limits each method.'),
            'ForbiddenGlobals' => new Translation($name, Status::Equivalent, ['no-global' => self::ERROR], notes: ['The superglobals are for a PHP rule of the mago-migrate PHP Insights extension.'], extensionCodes: [PhpInsightsExtension::CODES[$name]]),
            'ForbiddenUsingGlobals' => new Translation($name, Status::Approximate, ['no-global' => self::ERROR, 'no-request-variable' => self::ERROR], notes: ['PHP Insights gives no file: parity cannot match its finding. Mago leaves the constants made with `define()` out, and the superglobals other than those of a request.']),
            'ForbiddenDefineGlobalConstants' => new Translation($name, Status::Approximate, ['disallowed-functions' => [...self::ERROR, 'functions' => ['define']]], notes: ['PHP Insights reports a file once, Mago every call.', ...([] === ($insight->options['ignore'] ?? []) ? [] : ['The names to `ignore` are not translated.'])]),
            'ForbiddenSecurityIssues' => Translation::missing($name, 'It checks the dependencies, not the code: run `composer audit`.'),
            'SyntaxCheck' => new Translation($name, Status::Equivalent, analyzerCodes: ['parse'], notes: ['Every Mago command reports what it cannot parse.']),
            default => isset(PhpInsightsExtension::CODES[$name]) ? new Translation(
                $name,
                \in_array($name, ['ForbiddenPrivateMethods', 'ForbiddenDefineFunctions'], true) ? Status::Approximate : Status::Equivalent,
                notes: [
                    'Runs as a PHP rule of the mago-migrate PHP Insights extension.',
                    ...match ($name) {
                        'ForbiddenPrivateMethods' => ['PHP Insights gives no file: parity cannot match its finding.'],
                        'ForbiddenDefineFunctions' => ['PHP Insights also takes the methods of an anonymous class for functions.'],
                        default => [],
                    },
                ],
                extensionCodes: [PhpInsightsExtension::CODES[$name]],
            ) : null,
        };
    }

    private function threshold(Insight $insight, string $option): int
    {
        $value = $insight->options[$option] ?? 5;

        return is_numeric($value) ? (int) $value : Migration::NEVER;
    }
}
