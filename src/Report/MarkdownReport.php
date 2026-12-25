<?php

declare(strict_types=1);

namespace MagoMigrate\Report;

use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\CsFixerParityChecker;
use MagoMigrate\Parity\Finding;
use MagoMigrate\Parity\FormattingParity;
use MagoMigrate\Parity\SourceParity;

final class MarkdownReport
{
    private const int SAMPLE = 10;

    /**
     * @param list<Comparison>|null $comparisons null when no parity run was made
     * @param string                $matchedBy   what two findings share to be the same
     */
    public function render(Migration $migration, ?array $comparisons = null, ?FormattingParity $formatting = null, string $matchedBy = 'file and line', ?SourceParity $source = null): string
    {
        $count = \count($migration->translations);
        $markdown = \sprintf("# Migration of the %s to Mago\n\n", $migration->source);
        $markdown .= \sprintf(
            "%d rules: %d equivalent, %d approximate, %s%d without a Mago check.\n",
            $count,
            \count($migration->withStatus(Status::Equivalent)),
            \count($migration->withStatus(Status::Approximate)),
            [] === $migration->withStatus(Status::Bridged) ? '' : \count($migration->withStatus(Status::Bridged)).' run through mago-phpstan-bridge, ',
            \count($migration->withStatus(Status::Missing)),
        );

        if ([] !== $migration->withStatus(Status::Missing)) {
            $markdown .= "\nFor a rule without a Mago check: keep running the source tool for it, or write it as a Mago extension.\n";
        }

        if ([] !== $migration->formatterSettings() || [] !== $this->formatted($migration)) {
            $markdown .= $this->formatterUsage($migration);
        } elseif (null === $migration->twigVersion && [] === $migration->guardRestrictions() && [] === $migration->guardRules() && [] === $migration->analyzerIgnore) {
            $markdown .= "\nMago enables many more rules by default than the ones migrated here, and `mago analyze` reports type errors the source tool never looked for. Disable what you do not want in the generated mago.toml.\n";
        }

        if ([] !== $migration->differences) {
            $markdown .= "\n## Differences\n\nFor every rule:\n\n";
            foreach ($migration->differences as $difference) {
                $markdown .= '- '.$difference."\n";
            }
        }

        if ([] !== $migration->unsupported) {
            // A reference (a PHPMD custom rule) is a name; anything else explains itself.
            $references = array_filter($migration->unsupported, static fn (string $item): bool => 1 !== preg_match('/\s/', $item));
            $markdown .= "\n## Not migrated\n\n".(\count($references) === \count($migration->unsupported) ? "Custom rules and external rulesets are not migrated:\n\n" : '');
            foreach ($migration->unsupported as $item) {
                $markdown .= '- '.(\in_array($item, $references, true) ? '`'.$item.'`' : $item)."\n";
            }
        }

        $markdown .= "\n## Rules\n\n| Rule | Status | Mago | Notes |\n|---|---|---|---|\n";
        foreach ($migration->translations as $translation) {
            $markdown .= \sprintf(
                "| %s | %s | %s | %s |\n",
                $translation->sourceRule,
                $translation->status->value,
                $this->cell($this->target($translation, null === $migration->twigVersion ? 'fmt' : 'twig:fmt')),
                $this->cell(implode(' ', $translation->notes)),
            );
        }

        if (null !== $comparisons) {
            $markdown .= $this->parity($comparisons, $matchedBy);
        }
        if (null !== $source) {
            $markdown .= $this->parity($source->comparisons, $matchedBy).$this->formattedRules($migration, $source);
        }

        if (null !== $formatting) {
            $markdown .= $this->formatting($migration, $formatting);
        }

        return $markdown;
    }

    /**
     * @return list<Translation> the translations Mago's formatter takes over
     */
    private function formatted(Migration $migration): array
    {
        return array_values(array_filter($migration->translations, static fn (Translation $translation): bool => Status::Missing !== $translation->status && [] === $translation->magoCodes()));
    }

    private function formatterUsage(Migration $migration): string
    {
        $rules = array_keys($migration->lintRules());
        [$tool, $fix, $check] = $this->commands($migration);
        [$lint, $fmt] = null === $migration->twigVersion ? ['mago lint', 'mago fmt'] : ['mago twig:lint', 'mago twig:fmt'];
        $markdown = \sprintf("\nMago's formatter prints the whole %s: what the configuration leaves free, it formats its own way too. Run the parity command to see how much of your code that changes.\n", null === $migration->twigVersion ? 'file' : 'content of the Twig tags');
        if ([] !== $migration->formatterDefaults) {
            $markdown .= "\nWhere it can, the generated configuration leaves that code as written: ".$this->options($migration->formatterDefaults).('PHP-CS-Fixer' === $tool ? '. PHP-CS-Fixer never breaks a line for its length, joins lines or sorts imports unless a fixer asks; lower `print-width` if you want Mago to.' : '.')."\n";
        }
        $markdown .= "\nTo fix the code, as `".$fix."` did:\n\n```bash\n";
        if ([] !== $rules) {
            $markdown .= $lint.' --fix '.implode(' ', [...CsFixerParityChecker::fixFlags($migration), '--only', implode(',', $rules)])."\n";
        }
        // `--fix` has nothing to do for the extension's rules, but a check needs them.
        $checked = [...$rules, ...$migration->extensionCodes()];
        $markdown .= $fmt."\n```\n\nTo check it, as `".$check.'` did: `'.$fmt.' --check`'.([] === $checked ? '' : ' and `'.$lint.' --only '.implode(',', $checked).'`').".\n";

        return $markdown;
    }

    /**
     * @return array{string, string, string} the source tool, its command to fix the code and the one to check it
     */
    private function commands(Migration $migration): array
    {
        return match (true) {
            null !== $migration->twigVersion => ['Twig-CS-Fixer', 'twig-cs-fixer fix', 'twig-cs-fixer lint'],
            str_starts_with($migration->source, 'PHP Insights') => ['PHP Insights', 'phpinsights fix', 'phpinsights'],
            str_starts_with($migration->source, 'PHP_CodeSniffer') => ['PHP_CodeSniffer', 'phpcbf', 'phpcs'],
            default => ['PHP-CS-Fixer', 'php-cs-fixer fix', 'php-cs-fixer fix --dry-run'],
        };
    }

    private function formattedRules(Migration $migration, SourceParity $parity): string
    {
        [$tool] = $this->commands($migration);
        $twig = null !== $migration->twigVersion;
        $markdown = \sprintf(
            "\n### Formatting\n\nWhat %s reports for the %s, on the %d files, then on a copy `%s` ran on. Mago changes %d files (%d lines added, %d removed).\n",
            $tool,
            match ($tool) {
                'Twig-CS-Fixer' => 'rules the formatter takes over',
                'PHP Insights' => 'sniffs the formatter takes over and for every fixer',
                default => 'sniffs the formatter takes over',
            },
            $parity->files,
            $twig ? 'mago twig:fmt' : ('PHP Insights' === $tool ? 'mago lint --fix` and `mago fmt' : 'mago fmt'),
            \count($parity->changedFiles),
            $parity->addedLines,
            $parity->removedLines,
        );
        foreach (array_count_values($parity->aborted) as $message => $count) {
            $markdown .= \sprintf("\n%d files left out of both tables: %s.\n", $count, $this->cell(trim((string) $message)));
        }
        if ([] === $parity->formatted) {
            return $markdown."\n".$tool." reports nothing, before or after.\n";
        }

        $statuses = [];
        foreach ($migration->translations as $translation) {
            $statuses[$translation->sourceRule] = $translation->status->value;
        }
        $markdown .= "\n| ".('PHP_CodeSniffer' === $tool ? 'Sniff' : 'Rule')." | Status | Before | After |\n|---|---|---|---|\n";
        foreach ($parity->formatted as $code => [$before, $after]) {
            $markdown .= \sprintf("| %s | %s | %d | %d |\n", $code, $statuses[$code], $before, \count($after));
        }
        foreach ($parity->formatted as $code => [, $after]) {
            if ([] !== $after) {
                $markdown .= "\n#### ".$code."\n".$this->sample('Left, on the lines Mago printed', $after);
            }
        }

        return $markdown;
    }

    private function formatting(Migration $migration, FormattingParity $parity): string
    {
        $markdown = "\n## Parity\n\n";
        $markdown .= \sprintf(
            "Mago ran on a copy of the %d files; PHP-CS-Fixer, with the original configuration, checked them before and after.\n\n",
            $parity->files,
        );
        $before = \count(array_unique(array_merge(...array_values($parity->before))));
        if (0 !== $before) {
            $markdown .= \sprintf("Before Mago, PHP-CS-Fixer would already change %d files: only what it changes after Mago and not before is counted below.\n\n", $before);
        }
        $markdown .= \sprintf(
            "Reformatting: Mago changes %d of the %d files (%d lines added, %d removed). On code PHP-CS-Fixer already accepts, that is the cost of the migration, made once.\n",
            \count($parity->changedFiles),
            $parity->files,
            $parity->addedLines,
            $parity->removedLines,
        );

        $remaining = $parity->remaining();
        if ([] === $remaining) {
            return $markdown."\nPHP-CS-Fixer has nothing left to change after Mago.\n";
        }

        $markdown .= "\nWhat PHP-CS-Fixer still changes after Mago, by fixer. PHP-CS-Fixer runs its fixers one after the other: a fixer listed may only be cleaning up after another one.\n\n| Fixer | Status | Files |\n|---|---|---|\n";
        $statuses = [];
        foreach ($migration->translations as $translation) {
            $statuses[$translation->sourceRule] = $translation->status->value;
        }
        foreach ($remaining as $fixer => $files) {
            $markdown .= \sprintf("| %s | %s | %d |\n", $fixer, $statuses[$fixer] ?? '—', \count($files));
        }

        foreach ($remaining as $fixer => $files) {
            $markdown .= \sprintf("\n### %s\n\n", $fixer);
            foreach (\array_slice($files, 0, self::SAMPLE) as $file) {
                $markdown .= '- `'.$file."`\n";
            }
            if (\count($files) > self::SAMPLE) {
                $markdown .= \sprintf("- … %d more\n", \count($files) - self::SAMPLE);
            }
        }

        return $markdown;
    }

    /**
     * @param list<Comparison> $comparisons
     */
    private function parity(array $comparisons, string $matchedBy): string
    {
        $markdown = "\n## Parity\n\nFindings matched by ".$matchedBy.".\n\n| Rules | Mago | Both | Source only | Mago only |\n|---|---|---|---|---|\n";
        foreach ($comparisons as $comparison) {
            $markdown .= \sprintf(
                "| %s | %s | %d | %d | %d |\n",
                [] === $comparison->sourceRules ? '—' : implode(', ', $comparison->sourceRules),
                [] === $comparison->magoCodes ? '—' : '`'.implode('`, `', $comparison->magoCodes).'`',
                \count($comparison->matched),
                \count($comparison->sourceOnly),
                \count($comparison->magoOnly),
            );
        }

        foreach ($comparisons as $comparison) {
            if ($comparison->isIdentical() || [] === $comparison->magoCodes) {
                continue;
            }

            $markdown .= "\n### ".([] === $comparison->sourceRules ? '`'.implode('`, `', $comparison->magoCodes).'`' : implode(', ', $comparison->sourceRules))."\n";
            $markdown .= $this->sample('Source only', $comparison->sourceOnly);
            $markdown .= $this->sample('Mago only', $comparison->magoOnly);
        }

        return $markdown;
    }

    /**
     * @param list<Finding> $findings
     */
    private function sample(string $title, array $findings): string
    {
        if ([] === $findings) {
            return '';
        }

        $markdown = \sprintf("\n%s (%d):\n\n", $title, \count($findings));
        foreach (\array_slice($findings, 0, self::SAMPLE) as $finding) {
            $markdown .= \sprintf("- `%s` %s\n", $finding->location(), $this->cell(trim($finding->message)));
        }
        if (\count($findings) > self::SAMPLE) {
            $markdown .= \sprintf("- … %d more\n", \count($findings) - self::SAMPLE);
        }

        return $markdown;
    }

    /** GitHub splits a table cell on `|`, even inside a code span. */
    private function cell(string $text): string
    {
        return str_replace(["\n", '|'], [' ', '\|'], $text);
    }

    private function target(Translation $translation, string $formatter): string
    {
        if ([] !== $translation->lintRules) {
            $targets = [];
            foreach ($translation->lintRules as $rule => $options) {
                $options = array_diff_key($options, ['enabled' => true, 'level' => true]);
                $targets[] = (str_starts_with($rule, 'twig-') ? '`twig:lint:' : '`lint:').$rule.'`'.([] === $options ? '' : ' '.$this->options($options));
            }

            return implode(', ', $targets);
        }

        $targets = [];
        if ([] !== $translation->guardRestrictions) {
            $count = \count($translation->guardRestrictions);
            $targets[] = \sprintf('`guard`: %d %s, %s', $count, 1 === $count ? 'restriction' : 'restrictions', isset($translation->guardRestrictions[0]['allow-from']) ? 'allow-from' : 'deny-from');
        }
        if ([] !== $translation->guardRules) {
            $count = \count($translation->guardRules);
            $targets[] = \sprintf('`guard`: %d perimeter %s', $count, 1 === $count ? 'rule' : 'rules');
        }
        if ([] !== $translation->extensionCodes) {
            $targets[] = '`extension:'.implode('`, `extension:', $translation->extensionCodes).'`';
        }
        if ([] !== $targets) {
            return implode(', ', $targets);
        }
        if ([] !== $translation->analyzerCodes) {
            return '`analyze:'.implode('`, `analyze:', $translation->analyzerCodes).'`';
        }

        if (Status::Missing !== $translation->status) {
            return '`'.$formatter.'`'.([] === $translation->formatterSettings ? '' : ' '.$this->options($translation->formatterSettings));
        }

        return '—';
    }

    /**
     * @param array<string, bool|int|float|string|list<string>> $options
     */
    private function options(array $options): string
    {
        $pairs = [];
        foreach ($options as $key => $value) {
            $pairs[] = $key.'='.(\is_array($value) ? implode(',', $value) : var_export($value, true));
        }

        return '('.implode(', ', $pairs).')';
    }
}
