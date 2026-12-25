<?php

declare(strict_types=1);

namespace MagoMigrate\Mapping;

/**
 * The files a configuration keeps one rule from, or runs it on.
 */
final readonly class FileScope
{
    /**
     * @param list<string>      $excludes as the source tool writes them
     * @param list<string|null> $globs    the same as globs, null for what a glob cannot say
     * @param list<string>      $only     the only files the rule runs on, as the source tool writes them
     */
    public function __construct(
        public array $excludes = [],
        public array $globs = [],
        public array $only = [],
    ) {
    }

    public function isEverywhere(): bool
    {
        return [] === $this->excludes && [] === $this->only;
    }
}
