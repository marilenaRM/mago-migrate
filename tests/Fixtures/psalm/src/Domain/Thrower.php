<?php

declare(strict_types=1);

namespace Fixture\App\Domain;

final class Thrower
{
    public function declared(): void
    {
        throw new \DomainException('Not documented.');
    }

    public function ignoredClass(): void
    {
        throw new \LogicException('Ignored.');
    }

    public function ignoredHierarchy(): void
    {
        throw new \UnexpectedValueException('A RuntimeException.');
    }
}
