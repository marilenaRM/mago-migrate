<?php

declare(strict_types=1);

namespace MagoMigrate\Phpmd;

/**
 * Reads what a PHPMD ruleset enables: an XML ruleset file, or PHPMD's comma-separated
 * built-in names ("cleancode,codesize") as its command line accepts them.
 */
final class RulesetReader
{
    public function read(string $ruleset): Ruleset
    {
        if (!is_file($ruleset)) {
            return $this->fromNames(explode(',', $ruleset));
        }

        $document = new \DOMDocument();
        if (!@$document->load($ruleset)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a readable PHPMD ruleset.', $ruleset));
        }

        if ('ruleset' !== $document->documentElement?->localName) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a PHPMD ruleset: its root element is not <ruleset>.', $ruleset));
        }

        // PHPMD reads a ruleset with or without its namespace declaration: elements are matched by local name.
        $xpath = new \DOMXPath($document);

        $rules = [];
        $unsupported = [];
        foreach ($xpath->query("/*[local-name()='ruleset']/*[local-name()='rule']") ?: [] as $element) {
            \assert($element instanceof \DOMElement);
            $reference = $element->getAttribute('ref');
            if ('' === $reference) {
                $unsupported[] = $element->getAttribute('name') ?: $element->getAttribute('class');

                continue;
            }

            [$set, $name] = $this->parseReference($reference);
            if (null === $set) {
                $unsupported[] = $reference;

                continue;
            }

            if (null === $name) {
                $excluded = [];
                foreach ($xpath->query("*[local-name()='exclude']", $element) ?: [] as $exclude) {
                    \assert($exclude instanceof \DOMElement);
                    $excluded[] = $exclude->getAttribute('name');
                }
                foreach (Catalogue::rulesIn($set) as $rule) {
                    // A rule referenced on its own keeps its properties, whatever the order of the references.
                    if (!\in_array($rule, $excluded, true)) {
                        $rules[$rule] ??= new Rule($rule, Catalogue::defaults($set, $rule) ?? []);
                    }
                }

                continue;
            }

            $defaults = Catalogue::defaults($set, $name);
            if (null === $defaults) {
                $unsupported[] = $reference;

                continue;
            }

            $rules[$name] = new Rule($name, [...$defaults, ...$this->properties($xpath, $element)], $this->priority($xpath, $element));
        }

        $excludePatterns = [];
        foreach ($xpath->query("/*[local-name()='ruleset']/*[local-name()='exclude-pattern']") ?: [] as $pattern) {
            $excludePatterns[] = trim((string) $pattern->nodeValue);
        }

        return new Ruleset(array_values($rules), $unsupported, $excludePatterns);
    }

    /**
     * @param list<string> $names
     */
    private function fromNames(array $names): Ruleset
    {
        $rules = [];
        foreach ($names as $name) {
            $set = trim($name);
            if (!Catalogue::hasRuleset($set)) {
                throw new \InvalidArgumentException(\sprintf('"%s" is neither a ruleset file nor a PHPMD built-in ruleset.', $set));
            }
            foreach (Catalogue::rulesIn($set) as $rule) {
                $rules[$rule] = new Rule($rule, Catalogue::defaults($set, $rule) ?? []);
            }
        }

        return new Ruleset(array_values($rules), [], []);
    }

    /**
     * @return array{0: string|null, 1: string|null} built-in ruleset and rule; [null, null] for a reference outside PHPMD's built-ins
     */
    private function parseReference(string $reference): array
    {
        if (1 !== preg_match('#^(?:.*/)?rulesets/(\w+)\.xml(?:/(\w+))?$#', $reference, $matches) || !Catalogue::hasRuleset($matches[1])) {
            return [null, null];
        }

        return [$matches[1], $matches[2] ?? null];
    }

    /**
     * @return array<string, string>
     */
    private function properties(\DOMXPath $xpath, \DOMElement $rule): array
    {
        $properties = [];
        foreach ($xpath->query("*[local-name()='properties']/*[local-name()='property']", $rule) ?: [] as $property) {
            \assert($property instanceof \DOMElement);
            $value = $property->hasAttribute('value')
                ? $property->getAttribute('value')
                : $this->text($xpath, "*[local-name()='value']", $property) ?? '';
            $properties[$property->getAttribute('name')] = $value;
        }

        return $properties;
    }

    private function priority(\DOMXPath $xpath, \DOMElement $rule): ?int
    {
        $priority = $this->text($xpath, "*[local-name()='priority']", $rule);

        return null === $priority ? null : (int) $priority;
    }

    private function text(\DOMXPath $xpath, string $expression, \DOMElement $context): ?string
    {
        $node = ($xpath->query($expression, $context) ?: null)?->item(0);

        return null === $node ? null : trim((string) $node->nodeValue);
    }
}
