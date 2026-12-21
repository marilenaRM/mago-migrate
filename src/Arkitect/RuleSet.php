<?php

declare(strict_types=1);

namespace MagoMigrate\Arkitect;

/**
 * One class set and the rules phpArkitect checks on its classes.
 */
final readonly class RuleSet
{
    /**
     * @param list<string> $directories the class set's directories, by real path
     * @param list<string> $files       the PHP files it lists once its exclusions are applied, by real path
     * @param list<Rule>   $rules
     */
    public function __construct(
        public array $directories,
        public array $files,
        public array $rules,
    ) {
    }

    /**
     * A file as phpArkitect names it in a violation: from the directory of the class set it is in.
     *
     * @param string $file a real path
     */
    public function relativePath(string $file): ?string
    {
        foreach ($this->directories as $directory) {
            if (str_starts_with($file, rtrim($directory, '/').'/')) {
                return substr($file, \strlen(rtrim($directory, '/').'/'));
            }
        }

        return null;
    }
}
