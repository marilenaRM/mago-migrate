<?php

declare(strict_types=1);

namespace MagoMigrate\Psalm;

/**
 * What `<issueHandlers>` says of one issue. The first path level that covers a file wins over the
 * handler's own level, which is an error unless it says otherwise, whatever the configuration's errorLevel.
 */
final readonly class IssueHandler
{
    public const string ERROR = 'error';

    /**
     * @param list<PathLevel> $pathLevels in the configuration's order
     * @param list<string>    $references the classes, methods, functions… the handler singles out, as the configuration names them
     */
    public function __construct(
        public string $level = self::ERROR,
        public array $pathLevels = [],
        public array $references = [],
    ) {
    }

    public function levelIn(string $path): string
    {
        foreach ($this->pathLevels as $pathLevel) {
            if ($pathLevel->covers($path)) {
                return $pathLevel->level;
            }
        }

        return $this->level;
    }

    /**
     * An issue named twice keeps what both handlers say; the later level wins when it is given.
     */
    public function merge(self $later, bool $laterHasLevel): self
    {
        return new self($laterHasLevel ? $later->level : $this->level, [...$this->pathLevels, ...$later->pathLevels], [...$this->references, ...$later->references]);
    }
}
