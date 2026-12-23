<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

/**
 * phpstan-doctrine's parameters the plugin follows, as the extension host's environment carries them.
 */
final readonly class Settings
{
    /**
     * @param string|null $objectManagerLoader a PHP file that returns the project's object manager or manager registry, absolute or relative to the worker's directory
     * @param string|null $repositoryClass     the repository of the entities that name none; Doctrine's EntityRepository when null
     * @param bool        $checkOrderByFields  whether the `$orderBy` of findBy() and findOneBy() is checked too, as PHPStan's bleeding edge does
     */
    public function __construct(
        public ?string $objectManagerLoader = null,
        public bool $reportUnknownTypes = false,
        public bool $allowNullablePropertyForRequiredField = false,
        public ?string $repositoryClass = null,
        public bool $checkOrderByFields = false,
    ) {
    }

    /** Only what differs from the defaults. */
    public function encode(): string
    {
        return json_encode((object) array_filter(get_object_vars($this), static fn (mixed $value): bool => null !== $value && false !== $value), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }

    public static function decode(string $json): self
    {
        /** @var array{objectManagerLoader?: string, reportUnknownTypes?: bool, allowNullablePropertyForRequiredField?: bool, repositoryClass?: string, checkOrderByFields?: bool} $settings */
        $settings = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return new self(...$settings);
    }
}
