<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Rule;

/**
 * PHPMD's ShortVariable: names shorter than the minimum.
 */
final class ShortVariable extends VariableName
{
    public const string CODE = 'phpmd-short-variable';

    /**
     * @param list<string> $exceptions variable names, without `$`, allowed to be short
     */
    public function __construct(
        private readonly int $minimum = 3,
        private readonly array $exceptions = [],
    ) {
    }

    protected function code(): string
    {
        return self::CODE;
    }

    protected function rule(): string
    {
        return 'ShortVariable';
    }

    protected function breaks(string $name): bool
    {
        return \strlen($name) < $this->minimum && !\in_array($name, $this->exceptions, true);
    }

    protected function message(string $name): string
    {
        return \sprintf('Avoid variables with short names like $%s. Configured minimum length is %d.', $name, $this->minimum);
    }

    protected function allowsLoopsAndCatches(): bool
    {
        return true;
    }
}
