<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

/**
 * How Mago's guard selects the classes of one layer.
 */
final readonly class Selection
{
    /**
     * @param list<string> $targets dependency selectors: fully qualified names, or globs where `*` matches within one namespace segment and `**` any number of them
     * @param list<string> $sources source namespace patterns, for `allow-from` and `deny-from`: a namespace stands for it and the namespaces under it
     * @param list<string> $notes   where the selection differs from the layer
     * @param list<string> $unselectable classes no source pattern takes: they share their namespace with classes outside the layer, or have none
     */
    public function __construct(
        public array $targets = [],
        public array $sources = [],
        public array $notes = [],
        public array $unselectable = [],
    ) {
    }

    public function with(self $other): self
    {
        return new self(
            array_values(array_unique([...$this->targets, ...$other->targets])),
            array_values(array_unique([...$this->sources, ...$other->sources])),
            array_values(array_unique([...$this->notes, ...$other->notes])),
            array_values(array_unique([...$this->unselectable, ...$other->unselectable])),
        );
    }
}
