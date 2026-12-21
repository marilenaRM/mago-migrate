<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * The findings of a group of source rules set against those of the Mago codes that take
 * them over, matched by file and line. Rules sharing a Mago check (PHPMD's two complexity
 * rules, its two camelCase variable rules) form one group: their findings cannot be told
 * apart on the Mago side.
 */
final readonly class Comparison
{
    /**
     * @param list<string>  $sourceRules
     * @param list<string>  $magoCodes
     * @param list<Finding> $matched     source findings Mago reports too
     * @param list<Finding> $sourceOnly
     * @param list<Finding> $magoOnly
     * @param list<Finding> $matchedMago the Mago findings matched, in no particular order
     */
    public function __construct(
        public array $sourceRules,
        public array $magoCodes,
        public array $matched,
        public array $sourceOnly,
        public array $magoOnly,
        public array $matchedMago = [],
    ) {
    }

    /**
     * @param list<string>  $sourceRules
     * @param list<string>  $magoCodes
     * @param list<Finding> $sourceFindings
     * @param list<Finding> $magoFindings
     */
    public static function of(array $sourceRules, array $magoCodes, array $sourceFindings, array $magoFindings): self
    {
        $source = array_values(array_filter($sourceFindings, static fn (Finding $finding): bool => \in_array($finding->check, $sourceRules, true)));
        $remaining = array_values(array_filter($magoFindings, static fn (Finding $finding): bool => \in_array($finding->check, $magoCodes, true)));

        // Same line first; then findings whose nodes overlap: PHPMD reports some on their enclosing method or class.
        $matched = [];
        $matchedMago = [];
        // Same message too first, for every finding: Deptrac and Mago report several dependencies on one line.
        $sameLocation = [];
        foreach ([true, false] as $sameMessage) {
            $unmatched = [];
            foreach ($sameMessage ? $source : $sameLocation as $finding) {
                $index = self::find($remaining, static fn (Finding $candidate): bool => $finding->location() === $candidate->location() && (!$sameMessage || $finding->message === $candidate->message));
                if (null === $index) {
                    $unmatched[] = $finding;

                    continue;
                }
                $matched[] = $finding;
                $matchedMago[] = $remaining[$index];
                array_splice($remaining, $index, 1);
            }
            $sameLocation = $unmatched;
        }

        // Overlapping nodes, closest first: a class-level finding must not take the method-level one inside it
        // when the class itself is reported too.
        $pairs = [];
        foreach ($unmatched as $sourceIndex => $finding) {
            foreach ($remaining as $magoIndex => $candidate) {
                if ($finding->covers($candidate)) {
                    $pairs[] = [abs($finding->line - $candidate->line), $sourceIndex, $magoIndex];
                }
            }
        }
        sort($pairs);

        $takenSource = [];
        $takenMago = [];
        foreach ($pairs as [, $sourceIndex, $magoIndex]) {
            if (!isset($takenSource[$sourceIndex]) && !isset($takenMago[$magoIndex])) {
                $takenSource[$sourceIndex] = true;
                $takenMago[$magoIndex] = true;
                $matched[] = $unmatched[$sourceIndex];
                $matchedMago[] = $remaining[$magoIndex];
            }
        }

        $sourceOnly = [];
        $remaining = array_values(array_diff_key($remaining, $takenMago));
        // PHPMD reports some findings on line 0 (a static call followed by an array access), with the class
        // name fully qualified: same file and message, leading backslashes aside.
        foreach (array_diff_key($unmatched, $takenSource) as $finding) {
            $index = 0 === $finding->line ? self::find($remaining, static fn (Finding $candidate): bool => $finding->file === $candidate->file && str_replace("'\\", "'", $finding->message) === str_replace("'\\", "'", $candidate->message)) : null;
            if (null === $index) {
                $sourceOnly[] = $finding;

                continue;
            }
            $matched[] = $finding;
            $matchedMago[] = $remaining[$index];
            array_splice($remaining, $index, 1);
        }

        return new self($sourceRules, $magoCodes, $matched, $sourceOnly, $remaining, $matchedMago);
    }

    public function isIdentical(): bool
    {
        return [] === $this->sourceOnly && [] === $this->magoOnly;
    }

    /**
     * @param list<Finding>           $findings
     * @param \Closure(Finding): bool $matches
     */
    private static function find(array $findings, \Closure $matches): ?int
    {
        foreach ($findings as $index => $finding) {
            if ($matches($finding)) {
                return $index;
            }
        }

        return null;
    }
}
