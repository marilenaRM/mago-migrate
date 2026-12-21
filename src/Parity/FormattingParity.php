<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

/**
 * What a formatting tool still changes after Mago, and what Mago changes in code the tool
 * accepts.
 */
final readonly class FormattingParity
{
    /**
     * @param array<string, list<string>> $before       fixer => files it changes in the code as it is, relative to the workspace
     * @param array<string, list<string>> $after        fixer => files it still changes after Mago
     * @param list<string>                $changedFiles files Mago rewrites
     */
    public function __construct(
        public int $files,
        public array $before,
        public array $after,
        public array $changedFiles,
        public int $addedLines,
        public int $removedLines,
    ) {
    }

    /**
     * @return array<string, list<string>> fixer => files it changes after Mago and not before: what Mago leaves or breaks
     */
    public function remaining(): array
    {
        $remaining = [];
        foreach ($this->after as $fixer => $files) {
            $new = array_values(array_diff($files, $this->before[$fixer] ?? []));
            if ([] !== $new) {
                $remaining[$fixer] = $new;
            }
        }

        return $remaining;
    }
}
