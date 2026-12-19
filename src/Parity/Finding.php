<?php

declare(strict_types=1);

namespace MagoMigrate\Parity;

final readonly class Finding
{
    public function __construct(
        public string $file,
        public int $line,
        /** the source rule or Mago code that reported it */
        public string $check,
        public string $message,
        /** the last line of the node it is reported on: tools disagree on whether a method starts at its attributes, its signature or its name */
        public ?int $endLine = null,
    ) {
    }

    public function covers(self $other): bool
    {
        return $this->file === $other->file
            && ($this->contains($other->line) || $other->contains($this->line));
    }

    private function contains(int $line): bool
    {
        return $this->line <= $line && $line <= ($this->endLine ?? $this->line);
    }

    public function location(): string
    {
        return $this->file.':'.$this->line;
    }
}
