<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\FileAnalysis;
use Mago\Sdk\Analyzer\ProjectAnalysis;
use Mago\Sdk\Analyzer\Type;
use Mago\Sdk\Span;

/**
 * The uses neither Mago's graph nor a hook tells, found in the files' text: they are rare, and a hook on every array, call and `&` is slow.
 */
final readonly class SourceScan
{
    private const int FLAGS = \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE;

    /** `[$object, 'method']` */
    private const string CALLABLE = '/(?:\[|\barray\s*\()\s*(\$[\w>:\s()$-]+?)\s*,\s*([\'"])(\w+)\2\s*,?\s*[\])]/i';

    /** `= &$object->property` and `= &self::$property`, in an argument or an array too; not `$a & $b`. */
    private const string REFERENCE = '/[=(,\[>]\s*&\s*(?:(\$\w+(?:\s*\??->\s*\w+)*?)\s*\??->\s*(\w+)|([\w\\\\]+)\s*::\s*\$(\w+))/';

    /** `constant('Class::NAME')` and `constant(Class::class.'::NAME')` */
    private const string CONSTANT = '/\bconstant\s*\(\s*(?:([\'"])([\w\\\\]+)::(\w+)\1|([\w\\\\]+)::class\s*\.\s*([\'"])::(\w+)\5)\s*,?\s*\)/i';

    public function __construct(
        private bool $ignoreMixed,
    ) {
    }

    /**
     * @return list<array{string, string, MemberKind|null, string, int}> as Accesses::all() gives them
     */
    public function accesses(ProjectAnalysis $analysis): array
    {
        $accesses = [];
        foreach ($analysis->files as $file) {
            $code = Source::contents($file->file);
            if (!$this->ignoreMixed) {
                $accesses = [...$accesses, ...$this->callables($file, $code)];
            }
            if (str_contains($code, '&')) {
                $accesses = [...$accesses, ...$this->references($file, $code)];
            }
            if (false !== stripos($code, 'constant')) {
                $accesses = [...$accesses, ...$this->constants($file, $code)];
            }
        }

        return $accesses;
    }

    /**
     * On an object or a class name of unknown class: Mago follows it on a class it knows.
     *
     * @return list<array{string, string, MemberKind|null, string, int}>
     */
    private function callables(FileAnalysis $file, string $code): array
    {
        preg_match_all(self::CALLABLE, $code, $matches, self::FLAGS);
        $types = $this->types($file, array_column($matches, 1));
        $accesses = [];
        foreach ($matches as $index => $match) {
            if (null === $types[$index] || Types::isUntyped($types[$index]) || Types::isAnyName($types[$index])) {
                $accesses[] = [Accesses::UNTYPED, $match[3][0], MemberKind::Method, $file->file, $match[0][1]];
            }
        }

        return $accesses;
    }

    /**
     * What is done through the reference is out of sight: the property counts as read and written.
     *
     * @return list<array{string, string, MemberKind|null, string, int}>
     */
    private function references(FileAnalysis $file, string $code): array
    {
        $accesses = [];
        preg_match_all(self::REFERENCE, $code, $matches, self::FLAGS);
        foreach ($matches as $match) {
            $object = $match[1] ?? ['', 0];
            $property = '::$'.($match[2][0] ?? '');
            if (isset($match[4])) {
                $subjects = [($match[3][0] ?? '').'::$'.$match[4][0]];
            } elseif ('$this' === $object[0]) {
                $subjects = ['static'.$property];
            } else {
                $type = $this->types($file, [$object])[0];
                $subjects = array_map(static fn (string $class): string => $class.$property, null === $type ? [] : Types::classes($type));
            }
            foreach ($subjects as $subject) {
                foreach ([MemberKind::Read, MemberKind::Write] as $kind) {
                    $accesses[] = [Accesses::ANY_MEMBER, $subject, $kind, $file->file, $match[0][1]];
                }
            }
        }

        return $accesses;
    }

    /**
     * @return list<array{string, string, MemberKind|null, string, int}>
     */
    private function constants(FileAnalysis $file, string $code): array
    {
        $accesses = [];
        preg_match_all(self::CONSTANT, $code, $matches, self::FLAGS);
        foreach ($matches as $match) {
            $subject = isset($match[6]) ? ($match[4][0] ?? '').'::'.$match[6][0] : str_replace('\\\\', '\\', $match[2][0] ?? '').'::'.($match[3][0] ?? '');
            $accesses[] = [Accesses::ANY_MEMBER, $subject, MemberKind::Constant, $file->file, $match[0][1]];
        }

        return $accesses;
    }

    /**
     * @param list<array{string, int}> $expressions the code and the offset of each
     *
     * @return list<Type|null>
     */
    private function types(FileAnalysis $file, array $expressions): array
    {
        return [] === $expressions ? [] : $file->getMultipleExpressionTypes(array_map(static fn (array $expression): Span => new Span($expression[1], $expression[1] + \strlen($expression[0])), $expressions));
    }
}
