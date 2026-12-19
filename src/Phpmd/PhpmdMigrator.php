<?php

declare(strict_types=1);

namespace MagoMigrate\Phpmd;

use MagoMigrate\Mapping\Migration;

final readonly class PhpmdMigrator
{
    public function __construct(
        private RulesetReader $reader = new RulesetReader(),
        private PhpmdMapping $mapping = new PhpmdMapping(),
    ) {
    }

    /**
     * @param list<string> $paths
     * @param list<string> $includes
     */
    public function migrate(string $ruleset, array $paths = [], array $includes = []): Migration
    {
        $rules = $this->reader->read($ruleset);
        $translations = array_map(fn (Rule $rule) => $this->mapping->translate($rule, $rules), $rules->rules);

        return new Migration(
            'PHPMD ruleset '.(is_file($ruleset) ? basename($ruleset) : $ruleset),
            $translations,
            $rules->unsupported,
            $rules->excludePatterns,
            $paths,
            $includes,
        );
    }
}
