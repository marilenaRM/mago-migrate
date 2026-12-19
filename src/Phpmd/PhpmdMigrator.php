<?php

declare(strict_types=1);

namespace MagoMigrate\Phpmd;

use MagoMigrate\Extension\PhpmdExtension;
use MagoMigrate\Mapping\Migration;

final readonly class PhpmdMigrator
{
    public const string EXTENSION_HOST = 'mago-migrate-phpmd';

    public function __construct(
        private RulesetReader $reader = new RulesetReader(),
        private PhpmdMapping $mapping = new PhpmdMapping(),
    ) {
    }

    /**
     * @param list<string> $paths
     * @param list<string> $includes
     * @param string       $extension the PHPMD extension worker, as Mago starts it from the configuration's directory
     */
    public function migrate(string $ruleset, array $paths = [], array $includes = [], string $extension = 'vendor/bin/phpmd-extension'): Migration
    {
        $rules = $this->reader->read($ruleset);
        $translations = array_map(fn (Rule $rule) => $this->mapping->translate($rule, $rules), $rules->rules);

        $environment = PhpmdExtension::environment($rules);
        $hosts = null === $environment ? [] : [self::EXTENSION_HOST => ['command' => ['php', $extension], 'environment' => [PhpmdExtension::RULES_VARIABLE => $environment]]];

        return new Migration(
            'PHPMD ruleset '.(is_file($ruleset) ? basename($ruleset) : $ruleset),
            $translations,
            $rules->unsupported,
            $rules->excludePatterns,
            $paths,
            $includes,
            $hosts,
        );
    }
}
