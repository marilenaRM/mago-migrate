<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\NodeAnalysisHook;
use Mago\Sdk\Span;
use Mago\Sdk\Syntax\NodeKind;

/**
 * The accesses Mago's reference graph has no target for: on a value of unknown class, which may use
 * any member of that name, and through a name only known at run time, which may use any member of the class.
 */
final readonly class UntypedAccesses implements NodeAnalysisHook
{
    public function __construct(
        private bool $ignoreMixed,
    ) {
    }

    public function getTargets(): array
    {
        return [
            NodeKind::MethodCall,
            NodeKind::NullSafeMethodCall,
            NodeKind::StaticMethodCall,
            NodeKind::MethodPartialApplication,
            NodeKind::StaticMethodPartialApplication,
            NodeKind::PropertyAccess,
            NodeKind::NullSafePropertyAccess,
            NodeKind::StaticPropertyAccess,
            NodeKind::ClassConstantAccess,
            NodeKind::Instantiation,
        ];
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::ReceiverType, FileAnalysisRequirement::TargetExpressionTypes, FileAnalysisRequirement::SourceText];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        match ($context->node->kind) {
            NodeKind::Instantiation => $this->analyzeInstantiation($context),
            default => $this->analyzeAccess($context),
        };
    }

    /** `new $class`: any constructor, or those of the class its name is known to descend from. */
    private function analyzeInstantiation(NodeAnalysisContext $context): void
    {
        if (1 !== preg_match('/^new\s*[$(]/i', $context->source->getText($context->node))) {
            return;
        }
        $type = $context->targetType;
        if (null === $type || Types::isUntyped($type)) {
            if (!$this->ignoreMixed) {
                Accesses::add($context->references, Accesses::UNTYPED, '__construct', MemberKind::Method, $context->source->path, $context->node->span->start);
            }

            return;
        }
        foreach (Types::classes($type) as $class) {
            Accesses::add($context->references, Accesses::ANY_MEMBER, $class.'::__construct', MemberKind::Method, $context->source->path, $context->node->span->start);
        }
    }

    private function analyzeAccess(NodeAnalysisContext $context): void
    {
        $static = NodeKind::StaticPropertyAccess === $context->node->kind;
        $property = $static || NodeKind::PropertyAccess === $context->node->kind || NodeKind::NullSafePropertyAccess === $context->node->kind;
        $partial = NodeKind::MethodPartialApplication === $context->node->kind || NodeKind::StaticMethodPartialApplication === $context->node->kind;
        // What Mago resolved has a type; a partial application always has one.
        if (!$partial && null !== $context->targetType && !Types::isUntyped($context->targetType)) {
            return;
        }
        $kinds = match (true) {
            $property => [MemberKind::Read, MemberKind::Write],
            NodeKind::ClassConstantAccess === $context->node->kind => [MemberKind::Constant],
            default => [MemberKind::Method],
        };
        $selector = $static ? self::staticProperty($context->source->getText($context->node)) : self::selector($context->source->getText($context->node), $kinds[0]);
        if (null === $selector) {
            return;
        }

        [$receiver, $name] = $selector;
        $type = $context->receiverType;
        if (null === $type && 1 === preg_match('/^(\w|\\\\)/', $receiver)) {
            // A class named in full: Mago knows it, unless only the member's name is unknown.
            if (null === $name) {
                foreach ($kinds as $kind) {
                    Accesses::add($context->references, Accesses::ANY_MEMBER, $receiver, $kind, $context->source->path, $context->node->span->start);
                }
            }

            return;
        }
        $type ??= $context->analysis->getExpressionType(new Span($context->node->span->start, $context->node->span->start + \strlen($receiver)));

        $offset = $context->node->span->start;
        foreach ($kinds as $kind) {
            if (null !== $name && (null === $type || Types::isUntyped($type) || Types::isAnyName($type)) && !$this->ignoreMixed) {
                Accesses::add($context->references, Accesses::UNTYPED, $kind->isProperty() ? '$'.$name : $name, $kind, $context->source->path, $offset);
            }
            if (null === $name && null !== $type) {
                foreach (Types::classes($type) as $class) {
                    Accesses::add($context->references, Accesses::ANY_MEMBER, $class, $kind, $context->source->path, $offset);
                }
            }
        }
    }

    /**
     * @return array{string, string|null}|null the class, and the property's name when it is written
     */
    private static function staticProperty(string $code): ?array
    {
        return 1 === preg_match('/^(.+)::\s*\$(?:(\w+)|.*)$/s', $code, $match) ? [rtrim($match[1]), ($match[2] ?? '') ?: null] : null;
    }

    /**
     * @return array{string, string|null}|null the receiver, and the member's name when it is written; null for neither
     */
    private static function selector(string $code, MemberKind $kind): ?array
    {
        if (MemberKind::Method === $kind) {
            // The arguments: from the parenthesis the last one closes.
            $depth = 0;
            $tokens = \PhpToken::tokenize('<?php '.$code);
            for ($index = \count($tokens) - 1; $index > 0; --$index) {
                $depth += match ($tokens[$index]->text) { ')' => 1, '(' => -1, default => 0 };
                if (0 === $depth && '(' === $tokens[$index]->text) {
                    $code = rtrim(substr($code, 0, $tokens[$index]->pos - 6));

                    break;
                }
            }
        }

        return 1 === preg_match('/^(.+?)\s*(?:\?->|->|::)\s*(?:(\w+)|\$+\w+|\{[^{}]*\})$/s', $code, $match) || 1 === preg_match('/^(.+)(?:\?->|->|::)\s*(\w+)?.*$/s', $code, $match)
            ? [rtrim($match[1]), '' === ($match[2] ?? '') ? null : $match[2]]
            : null;
    }
}
