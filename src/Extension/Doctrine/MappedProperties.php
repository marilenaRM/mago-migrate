<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\MappingException;
use Mago\Sdk\Analyzer\IssueFilterContext;
use Mago\Sdk\Analyzer\IssueFilterDecision;
use Mago\Sdk\Analyzer\IssueFilterHook;
use Mago\Sdk\Analyzer\PropertyInitializationProvider;
use Mago\Sdk\Analyzer\PropertyInitializationProviderContext;
use Mago\Sdk\Analyzer\PropertyTarget;

/**
 * Doctrine reads every mapped property, and writes the generated ones: phpstan-doctrine's PropertiesExtension.
 */
final readonly class MappedProperties implements PropertyInitializationProvider, IssueFilterHook
{
    public function __construct(
        private Metadata $metadata,
    ) {
    }

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties('*')];
    }

    public function isPropertyInitialized(PropertyInitializationProviderContext $context): bool
    {
        $metadata = $this->metadata->of($context->declaringClass);
        $property = ltrim($context->property->name, '$');
        if (null === $metadata || (!$metadata->hasField($property) && !$metadata->hasAssociation($property))) {
            return false;
        }

        return (!$metadata->isIdentifierNatural() && \in_array($property, self::identifiers($metadata), true))
            || ($metadata->isReadOnly && null === $metadata->getReflectionClass()->getConstructor());
    }

    public function getCodes(): array
    {
        return ['unused-property', 'write-only-property'];
    }

    public function filterIssue(IssueFilterContext $context): IssueFilterDecision
    {
        // "Property `$id` is never used.": the class is the one around the property.
        if (1 !== preg_match('/`\$(\w+)`/', $context->issue->message, $property) || !isset($context->issue->annotations[0])) {
            return IssueFilterDecision::Keep;
        }
        $class = Source::classAt($context->contents, $context->issue->annotations[0]->span->start);
        $metadata = null === $class ? null : $this->metadata->of($class);

        return null !== $metadata && ($metadata->hasField($property[1]) || $metadata->hasAssociation($property[1])) ? IssueFilterDecision::Remove : IssueFilterDecision::Keep;
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return list<string>
     */
    public static function identifiers(ClassMetadata $metadata): array
    {
        try {
            return array_values($metadata->getIdentifierFieldNames());
        } catch (MappingException) {
            return [];
        }
    }
}
