<?php

declare(strict_types=1);

namespace MagoMigrate\Report;

use MagoMigrate\Mapping\Migration;
use MagoMigrate\Mapping\Status;
use MagoMigrate\Mapping\Translation;
use MagoMigrate\Parity\Comparison;
use MagoMigrate\Parity\Finding;

final class MarkdownReport
{
    private const int SAMPLE = 10;

    /**
     * @param list<Comparison>|null $comparisons null when no parity run was made
     */
    public function render(Migration $migration, ?array $comparisons = null): string
    {
        $count = \count($migration->translations);
        $markdown = \sprintf("# Migration of the %s to Mago\n\n", $migration->source);
        $markdown .= \sprintf(
            "%d rules: %d equivalent, %d approximate, %d without a Mago check.\n",
            $count,
            \count($migration->withStatus(Status::Equivalent)),
            \count($migration->withStatus(Status::Approximate)),
            \count($migration->withStatus(Status::Missing)),
        );

        if ([] !== $migration->withStatus(Status::Missing)) {
            $markdown .= "\nFor a rule without a Mago check: keep running the source tool for it, or write it as a Mago extension.\n";
        }

        $markdown .= "\nMago enables many more rules by default than the ones migrated here, and `mago analyze` reports type errors PHPMD never looked for. Disable what you do not want in the generated mago.toml.\n";

        if ([] !== $migration->unsupported) {
            $markdown .= "\n## Not read\n\nCustom rules and external rulesets are not migrated:\n\n";
            foreach ($migration->unsupported as $reference) {
                $markdown .= '- `'.$reference."`\n";
            }
        }

        $markdown .= "\n## Rules\n\n| Rule | Status | Mago | Notes |\n|---|---|---|---|\n";
        foreach ($migration->translations as $translation) {
            $markdown .= \sprintf(
                "| %s | %s | %s | %s |\n",
                $translation->sourceRule,
                $translation->status->value,
                $this->cell($this->target($translation)),
                $this->cell(implode(' ', $translation->notes)),
            );
        }

        if (null !== $comparisons) {
            $markdown .= $this->parity($comparisons);
        }

        return $markdown;
    }

    /**
     * @param list<Comparison> $comparisons
     */
    private function parity(array $comparisons): string
    {
        $markdown = "\n## Parity\n\nFindings matched by file and line.\n\n| Rules | Mago | Both | Source only | Mago only |\n|---|---|---|---|---|\n";
        foreach ($comparisons as $comparison) {
            $markdown .= \sprintf(
                "| %s | %s | %d | %d | %d |\n",
                implode(', ', $comparison->sourceRules),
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

            $markdown .= "\n### ".implode(', ', $comparison->sourceRules)."\n";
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

    private function target(Translation $translation): string
    {
        if ([] !== $translation->lintRules) {
            $targets = [];
            foreach ($translation->lintRules as $rule => $options) {
                $options = array_diff_key($options, ['enabled' => true, 'level' => true]);
                $targets[] = '`lint:'.$rule.'`'.([] === $options ? '' : ' '.$this->options($options));
            }

            return implode(', ', $targets);
        }

        if ([] !== $translation->extensionCodes) {
            return '`extension:'.implode('`, `extension:', $translation->extensionCodes).'`';
        }

        if ([] !== $translation->analyzerCodes) {
            return '`analyze:'.implode('`, `analyze:', $translation->analyzerCodes).'`';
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
