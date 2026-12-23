<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * Matches the findings of a source tool to Mago's issues through a table of codes: same file, then
 * same line or a Mago issue whose node spans the line, and a code the finding's check maps to.
 * A Mago issue matches one finding at most, unless they are shared.
 */
final readonly class CodeMatcher
{
    /**
     * @param bool $shared whether a Mago issue also stands for findings of other checks on its line: Psalm has
     *                     several issues for what Mago reports once
     * @param (\Closure(Finding): ?string)|null $subject the function or class a finding names when its line may differ
     *                                                  between the tools, or its file (a property a parent class
     *                                                  declares): the last resort. An issue
     *                                                  matched so may be one matched already.
     */
    public function __construct(
        private bool $shared = false,
        private ?\Closure $subject = null,
    ) {
    }

    /**
     * @param list<Finding>               $source
     * @param list<Finding>               $mago
     * @param array<string, list<string>> $codes  the Mago codes of each source check
     *
     * @return list<Comparison> one per check the source tool reports, then one per Mago code with issues no finding matches
     */
    public function compare(array $source, array $mago, array $codes): array
    {
        // Same line first, for every finding, then nodes spanning the line: a finding must not take, through
        // a multi-line node, the issue another one has on its own line.
        $pairs = [];
        $taken = [];
        foreach ([true, false] as $sameLine) {
            foreach ($source as $index => $finding) {
                if (isset($pairs[$index])) {
                    continue;
                }
                foreach ($mago as $candidate => $issue) {
                    if (!isset($taken[$candidate]) && \in_array($issue->check, $codes[$finding->check] ?? [], true)
                        && ($sameLine ? $finding->location() === $issue->location() : $issue->covers($finding))) {
                        $pairs[$index] = $candidate;
                        $taken[$candidate] = [$finding->check => true];

                        break;
                    }
                }
            }
        }

        if ($this->shared) {
            foreach ($source as $index => $finding) {
                foreach (isset($pairs[$index]) ? [] : $taken as $candidate => $checks) {
                    if (!isset($checks[$finding->check]) && \in_array($mago[$candidate]->check, $codes[$finding->check] ?? [], true)
                        && $finding->location() === $mago[$candidate]->location()) {
                        $pairs[$index] = $candidate;
                        $taken[$candidate][$finding->check] = true;

                        break;
                    }
                }
            }
        }

        if (null !== $this->subject) {
            $subjects = array_map($this->subject, $mago);
            foreach ($source as $index => $finding) {
                $subject = isset($pairs[$index]) ? null : ($this->subject)($finding);
                foreach (null === $subject ? [] : array_keys($subjects, $subject, true) as $candidate) {
                    if (\in_array($mago[$candidate]->check, $codes[$finding->check] ?? [], true)) {
                        $pairs[$index] = $candidate;
                        $taken[$candidate][$finding->check] = true;

                        break;
                    }
                }
            }
        }

        /** @var array<string, array{matched: list<Finding>, matchedMago: list<Finding>, only: list<Finding>}> $byCheck */
        $byCheck = [];
        foreach ($source as $index => $finding) {
            $byCheck[$finding->check] ??= ['matched' => [], 'matchedMago' => [], 'only' => []];
            if (isset($pairs[$index])) {
                $byCheck[$finding->check]['matched'][] = $finding;
                $byCheck[$finding->check]['matchedMago'][] = $mago[$pairs[$index]];
            } else {
                $byCheck[$finding->check]['only'][] = $finding;
            }
        }
        ksort($byCheck);

        $comparisons = [];
        foreach ($byCheck as $check => $group) {
            $comparisons[] = new Comparison([$check], $codes[$check] ?? [], $group['matched'], $group['only'], [], $group['matchedMago']);
        }

        $magoOnly = [];
        foreach ($mago as $candidate => $issue) {
            if (!isset($taken[$candidate])) {
                $magoOnly[$issue->check][] = $issue;
            }
        }
        ksort($magoOnly);
        foreach ($magoOnly as $code => $issues) {
            $comparisons[] = new Comparison([], [$code], [], [], $issues);
        }

        return $comparisons;
    }
}
