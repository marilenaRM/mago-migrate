<?php

declare(strict_types=1);

namespace MagoMigrate\TwigCsFixer;

/**
 * What Twig-CS-Fixer makes of a configuration.
 */
final readonly class Config
{
    /**
     * @param list<Rule>   $rules
     * @param list<string> $directories where the finder looks, absolute
     * @param list<string> $files       the files it finds, absolute
     * @param string|null  $twigVersion the version of Twig that Twig-CS-Fixer runs with
     */
    public function __construct(
        public array $rules,
        public array $directories = [],
        public array $files = [],
        public ?string $twigVersion = null,
    ) {
    }
}
