<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\FileAnalysisRequirement;
use Mago\Sdk\Analyzer\MethodCallAnalysisHook;
use Mago\Sdk\Analyzer\MethodTarget;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Analyzer\Type;

/**
 * The objects a call hands to a Twig template, a Symfony form or PHP's reflection, which use their members out of Mago's sight.
 */
final readonly class ObjectsGiven implements MethodCallAnalysisHook
{
    /** Class => method => the position of the arguments: a template's parameters, a form's data and options, a form type's options. */
    private const array CALLS = [
        'Symfony\Bundle\FrameworkBundle\Controller\AbstractController' => [
            'render' => [Accesses::TEMPLATE, 1],
            'renderView' => [Accesses::TEMPLATE, 1],
            'renderForm' => [Accesses::TEMPLATE, 1],
            'renderBlock' => [Accesses::TEMPLATE, 2],
            'renderBlockView' => [Accesses::TEMPLATE, 2],
            'stream' => [Accesses::TEMPLATE, 1],
            'createForm' => [Accesses::FORM, 1],
            'createFormBuilder' => [Accesses::FORM, 0],
        ],
        'Twig\Environment' => ['render' => [Accesses::TEMPLATE, 1], 'display' => [Accesses::TEMPLATE, 1]],
        'Twig\TemplateWrapper' => [
            'render' => [Accesses::TEMPLATE, 0],
            'display' => [Accesses::TEMPLATE, 0],
            'stream' => [Accesses::TEMPLATE, 0],
            'renderBlock' => [Accesses::TEMPLATE, 1],
            'displayBlock' => [Accesses::TEMPLATE, 1],
            'streamBlock' => [Accesses::TEMPLATE, 1],
        ],
        'Symfony\Component\Form\FormFactoryInterface' => [
            'create' => [Accesses::FORM, 1],
            'createBuilder' => [Accesses::FORM, 1],
            'createNamed' => [Accesses::FORM, 2],
            'createNamedBuilder' => [Accesses::FORM, 2],
        ],
        'Symfony\Component\OptionsResolver\OptionsResolver' => ['setDefaults' => [Accesses::FORM, -1], 'setDefault' => [Accesses::FORM, -1]],
    ];

    /** ReflectionClass's methods that give members, by name or all at once. */
    private const array REFLECTION = [
        'getMethod' => [MemberKind::Method, 0],
        'getMethods' => [MemberKind::Method, null],
        'newInstance' => [MemberKind::Method, '__construct'],
        'newInstanceArgs' => [MemberKind::Method, '__construct'],
        'getProperty' => [MemberKind::Read, 0],
        'getProperties' => [MemberKind::Read, null],
        'getConstant' => [MemberKind::Constant, null],
        'getReflectionConstant' => [MemberKind::Constant, null],
        'getConstants' => [MemberKind::Constant, null],
        'getReflectionConstants' => [MemberKind::Constant, null],
        'getCase' => [MemberKind::EnumCase, null],
        'getCases' => [MemberKind::EnumCase, null],
    ];

    /**
     * @param list<string> $kinds the accesses to look for
     */
    public function __construct(
        private array $kinds,
        private bool $reflection,
    ) {
    }

    public function getTargets(): array
    {
        $targets = $this->reflection ? array_map(static fn (string $method): MethodTarget => MethodTarget::exact('ReflectionClass', $method), array_keys(self::REFLECTION)) : [];
        foreach (self::CALLS as $class => $methods) {
            foreach ($methods as $method => [$access]) {
                if (\in_array($access, $this->kinds, true)) {
                    $targets[] = MethodTarget::exact($class, $method);
                }
            }
        }

        // Without any framework nor reflection, a method nobody calls.
        return [] === $targets ? [MethodTarget::exact(self::class, 'analyze')] : $targets;
    }

    public function getRequirements(): array
    {
        return [FileAnalysisRequirement::ReceiverType, FileAnalysisRequirement::ArgumentTypes, FileAnalysisRequirement::SourceText];
    }

    public function analyze(NodeAnalysisContext $context): void
    {
        if (1 !== preg_match('/(?:->|::)\s*(\w+)\s*\($/', $this->head($context), $match)) {
            return;
        }
        $receivers = null === $context->receiverType ? [] : Types::classes($context->receiverType);
        $method = strtolower($match[1]);

        foreach (self::REFLECTION as $name => [$kind, $selector]) {
            if (strtolower($name) === $method && 0 === strcasecmp($receivers[0] ?? '', 'ReflectionClass')) {
                $names = \is_int($selector) ? array_map(static fn (string $member): string => $kind->isProperty() ? '$'.$member : strtolower($member), $this->strings($context->argumentTypes[$selector] ?? null)) : (array) $selector;
                foreach (\array_slice($receivers, 1) as $class) {
                    foreach ([] === $names ? [''] : $names as $member) {
                        foreach ($kind->isProperty() ? [MemberKind::Read, MemberKind::Write] : [$kind] as $each) {
                            Accesses::add($context->references, Accesses::ANY_MEMBER, $class.('' === $member ? '' : '::'.$member), $each, $context->source->path, $context->node->span->start);
                        }
                    }
                }

                return;
            }
        }

        foreach (self::CALLS as $class => $methods) {
            foreach ($methods as $name => [$access, $position]) {
                if (strtolower($name) !== $method || !$this->isOne($context, $receivers, $class)) {
                    continue;
                }
                foreach (Accesses::TEMPLATE === $access ? $this->classes($context->argumentTypes[$position] ?? null) : $this->formData($context->argumentTypes, $position) as $given) {
                    Accesses::add($context->references, $access, $given, null, $context->source->path, $context->node->span->start);
                }

                return;
            }
        }
    }

    /** The call without its arguments. */
    private function head(NodeAnalysisContext $context): string
    {
        $code = $context->source->getText($context->node);
        $depth = 0;
        foreach (array_reverse(\PhpToken::tokenize('<?php '.$code)) as $token) {
            $depth += match ($token->text) { ')' => 1, '(' => -1, default => 0 };
            if (0 === $depth && '(' === $token->text) {
                return substr($code, 0, $token->pos - 5);
            }
        }

        return $code;
    }

    /**
     * @param list<string> $receivers
     */
    private function isOne(NodeAnalysisContext $context, array $receivers, string $class): bool
    {
        foreach ($receivers as $receiver) {
            if (0 === strcasecmp($receiver, $class) || \in_array(strtolower($class), array_map(strtolower(...), $context->codebase->getClassAncestors($receiver)), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The form's `data_class`, else the class of its data.
     *
     * @param list<Type|null> $arguments
     *
     * @return list<string>
     */
    private function formData(array $arguments, int $position): array
    {
        $options = $arguments[$position + 1] ?? null;
        $declared = null === $options ? null : Types::entry($options, 'data_class');
        // setDefault('data_class', X::class)
        if (-1 === $position && null !== $options && ['data_class'] === Types::strings($options)) {
            $declared = $arguments[1] ?? null;
        }
        if (null !== $declared) {
            return Types::strings($declared);
        }

        return -1 === $position ? [] : $this->classes($arguments[$position] ?? null);
    }

    /**
     * @return list<string>
     */
    private function classes(?Type $type): array
    {
        return null === $type ? [] : Types::classes($type);
    }

    /**
     * @return list<string>
     */
    private function strings(?Type $type): array
    {
        return null === $type ? [] : Types::strings($type);
    }
}
