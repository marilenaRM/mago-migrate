<?php

declare(strict_types=1);

namespace MagoMigrate\Deptrac;

/**
 * A class-like Deptrac sorts into layers.
 */
final readonly class Symbol
{
    public const string CLASS_ = 'class';
    public const string INTERFACE = 'interface';
    public const string TRAIT = 'trait';
    public const string ENUM = 'enum';

    /**
     * @param string      $name the fully qualified name, without a leading backslash
     * @param string|null $kind one of the constants, or null for a symbol only known by name
     * @param string|null $file its real path, or null for a symbol only known by name
     */
    public function __construct(
        public string $name,
        public ?string $kind = null,
        public ?string $file = null,
    ) {
    }

    public function namespace(): string
    {
        $separator = strrpos($this->name, '\\');

        return false === $separator ? '' : substr($this->name, 0, $separator);
    }
}
