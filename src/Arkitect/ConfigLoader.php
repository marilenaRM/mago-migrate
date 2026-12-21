<?php

declare(strict_types=1);

namespace MagoMigrate\Arkitect;

use Arkitect\ClassSet;
use Arkitect\ClassSetRules;
use Arkitect\CLI\Config as ArkitectConfig;
use Arkitect\Expression\Expression;
use Arkitect\Rules\ArchRule;
use Arkitect\Rules\Constraints;
use Arkitect\Rules\Specs;

/**
 * Runs a phparkitect.php, as phpArkitect does, and reads back its class sets and rules.
 *
 * The configuration is a closure that fills a Config: it runs from its own directory, where
 * phpArkitect is run, so that a relative class set directory means the same thing.
 */
final class ConfigLoader
{
    /** @var array<string, Config> */
    private array $configs = [];

    public function load(string $file): Config
    {
        if (!class_exists(ArkitectConfig::class)) {
            throw new \RuntimeException('phpArkitect is not installed: run `composer require --dev phparkitect/phparkitect`.');
        }

        $path = realpath($file) ?: throw new \InvalidArgumentException(\sprintf('%s does not exist.', $file));
        if (isset($this->configs[$path])) {
            return $this->configs[$path];
        }

        $directory = \dirname($path);
        $config = new ArkitectConfig();
        self::inDirectory($directory, static function () use ($path, $config): void {
            $callback = require $path;
            if (!\is_callable($callback)) {
                throw new \InvalidArgumentException(\sprintf('%s does not return a phpArkitect configuration closure.', $path));
            }
            $callback($config);
        });

        $sets = [];
        $index = 0;
        foreach ($config->getClassSetRules() as $classSetRules) {
            /** @var ClassSetRules $classSetRules */
            $classSet = $classSetRules->getClassSet();
            $files = self::inDirectory($directory, static function () use ($classSet): array {
                $files = [];
                foreach ($classSet as $file) {
                    $files[] = realpath($file->getPathname()) ?: $file->getPathname();
                }

                return $files;
            });
            /** @var list<string> $directories */
            $directories = self::property($classSet, 'directoryList', ClassSet::class);
            $rules = [];
            foreach ($classSetRules->getRules() as $archRule) {
                \assert($archRule instanceof ArchRule);
                $rules[] = self::rule(++$index, \count($sets), $archRule);
            }
            $sets[] = new RuleSet(
                self::directories($directory, $directories),
                $files,
                $rules,
            );
        }

        return $this->configs[$path] = new Config($path, $sets, $config->isParseCustomAnnotationsEnabled());
    }

    /**
     * The directories as Finder reads them: a glob pattern, braces included, stands for every
     * directory it matches.
     *
     * @param list<string> $directories
     *
     * @return list<string>
     */
    private static function directories(string $base, array $directories): array
    {
        $resolved = [];
        foreach ($directories as $dir) {
            $dir = str_starts_with($dir, '/') ? $dir : $base.'/'.$dir;
            $matches = glob($dir, (\defined('GLOB_BRACE') ? \GLOB_BRACE : 0) | \GLOB_ONLYDIR | \GLOB_NOSORT) ?: [$dir];
            foreach ($matches as $match) {
                $resolved[] = realpath($match) ?: $match;
            }
        }

        return array_values(array_unique($resolved));
    }

    private static function rule(int $index, int $set, ArchRule $archRule): Rule
    {
        $specs = self::property($archRule, 'thats', ArchRule::class);
        $constraints = self::property($archRule, 'shoulds', ArchRule::class);
        \assert($specs instanceof Specs && $constraints instanceof Constraints);
        /** @var list<Expression> $thats */
        $thats = self::property($specs, 'expressions');
        /** @var list<Expression> $shoulds */
        $shoulds = self::property($constraints, 'expressions');
        /** @var string $because */
        $because = self::property($archRule, 'because', ArchRule::class);
        /** @var list<string> $except */
        $except = self::property($archRule, 'classesToBeExcluded', ArchRule::class);

        return new Rule($index, $set, $archRule, $thats, $shoulds, $because, $except);
    }

    /**
     * The value of a private property, read where it is declared.
     *
     * @param class-string|null $class the class declaring it, by default the object's own
     */
    public static function property(object $object, string $name, ?string $class = null): mixed
    {
        $property = new \ReflectionProperty($class ?? $object::class, $name);

        return $property->getValue($object);
    }

    /**
     * A private property holding a pattern or a list of them.
     *
     * @return list<string>
     */
    public static function strings(object $object, string $name): array
    {
        $value = self::property($object, $name);

        return array_values(array_map(strval(...), array_filter(\is_array($value) ? $value : [$value], \is_string(...))));
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private static function inDirectory(string $directory, callable $callback): mixed
    {
        $cwd = getcwd();
        chdir($directory);
        try {
            return $callback();
        } finally {
            if (false !== $cwd) {
                chdir($cwd);
            }
        }
    }
}
