<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\Type\Visibility;

/**
 * The tests, their hooks and their data providers.
 */
final readonly class Phpunit implements Framework
{
    private const string ATTRIBUTES = 'PHPUnit\Framework\Attributes\\';
    private const array RUN = [self::ATTRIBUTES.'Test', self::ATTRIBUTES.'After', self::ATTRIBUTES.'AfterClass', self::ATTRIBUTES.'Before', self::ATTRIBUTES.'BeforeClass', self::ATTRIBUTES.'PostCondition', self::ATTRIBUTES.'PreCondition'];

    public function mark(Roots $roots): void
    {
        $project = $roots->project;
        foreach (array_keys($project->classes) as $class) {
            if (!$project->is($class, 'PHPUnit\Framework\TestCase')) {
                continue;
            }
            foreach ($project->all(MemberKind::Method, $class) as $name => $definer) {
                $method = $project->methods[$definer][$name];
                if (Visibility::Private !== $method->visibility) {
                    $this->markMethod($roots, $class, $name, $method);
                }
            }
        }
    }

    private function markMethod(Roots $roots, string $class, string $name, FunctionLikeMetadata $method): void
    {
        $docblock = $method->hasDocblock ? Source::docblock($method->location) : '';
        if (str_starts_with($name, 'test') || $roots->has($method->attributes, self::RUN) || 1 === preg_match('/@(test|after|afterClass|before|beforeClass|postCondition|preCondition)\b/', $docblock)) {
            $roots->method($class, $name);
        }
        foreach ($roots->attributes($method->attributes, [self::ATTRIBUTES.'DataProvider']) as $attribute) {
            $roots->methodsNamedIn($class, $attribute->getArgument(0, 'methodName')?->valueType);
        }
        foreach ($roots->attributes($method->attributes, [self::ATTRIBUTES.'DataProviderExternal']) as $attribute) {
            $external = $attribute->getArgument(0, 'className')?->valueType;
            foreach (null === $external ? [] : Types::strings($external) as $provider) {
                $roots->methodsNamedIn($provider, $attribute->getArgument(1, 'methodName')?->valueType);
            }
        }
        preg_match_all('/@dataProvider\s+\\\\?(?:([\w\\\\]+)::)?(\w+)/', $docblock, $providers, \PREG_SET_ORDER);
        foreach ($providers as [, $external, $provider]) {
            $roots->method('' === $external ? $class : $external, $provider);
        }
    }
}
