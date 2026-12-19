<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Rule;

use MagoMigrate\Extension\ClassLike;

/**
 * PHPMD's LongVariable: names longer than the maximum, once the listed prefix and suffix are taken off.
 */
final class LongVariable extends VariableName
{
    public const string CODE = 'phpmd-long-variable';

    /**
     * @param list<string> $prefixes
     * @param list<string> $suffixes
     */
    public function __construct(
        private readonly int $maximum = 20,
        private readonly array $prefixes = [],
        private readonly array $suffixes = [],
    ) {
    }

    protected function code(): string
    {
        return self::CODE;
    }

    protected function rule(): string
    {
        return 'LongVariable';
    }

    protected function breaks(string $name): bool
    {
        return ClassLike::lengthWithout($name, $this->prefixes, $this->suffixes) > $this->maximum;
    }

    protected function message(string $name): string
    {
        return \sprintf('Avoid excessively long variable names like $%s. Keep variable name length under %d.', $name, $this->maximum);
    }

    protected function allowsLoopsAndCatches(): bool
    {
        return false;
    }
}
