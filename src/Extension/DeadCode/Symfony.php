<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\DeadCode;

use Mago\Sdk\Analyzer\Metadata\AttributeMetadata;
use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;

/**
 * What Symfony calls, builds and fills: from the compiled container, the configuration, the attributes and the events.
 */
final readonly class Symfony implements Framework
{
    /** The attributes of a method Symfony calls. */
    private const array CALLED = [
        'Symfony\Component\Routing\Attribute\Route',
        'Symfony\Component\Routing\Annotation\Route',
        'Symfony\Component\Console\Attribute\AsCommand',
        'Symfony\Component\Console\Attribute\Interact',
        'Symfony\Component\EventDispatcher\Attribute\AsEventListener',
        'Symfony\Component\Messenger\Attribute\AsMessageHandler',
        'Symfony\Component\Scheduler\Attribute\AsCronTask',
        'Symfony\Component\Scheduler\Attribute\AsPeriodicTask',
        'Symfony\Component\Validator\Constraints\Callback',
        'Symfony\Component\Workflow\Attribute\AsAnnounceListener',
        'Symfony\Component\Workflow\Attribute\AsCompletedListener',
        'Symfony\Component\Workflow\Attribute\AsEnterListener',
        'Symfony\Component\Workflow\Attribute\AsEnteredListener',
        'Symfony\Component\Workflow\Attribute\AsGuardListener',
        'Symfony\Component\Workflow\Attribute\AsLeaveListener',
        'Symfony\Component\Workflow\Attribute\AsTransitionListener',
        'Symfony\Contracts\Service\Attribute\Required',
        'Symfony\UX\LiveComponent\Attribute\LiveAction',
        'Symfony\UX\LiveComponent\Attribute\PostHydrate',
        'Symfony\UX\LiveComponent\Attribute\PreDehydrate',
        'Symfony\UX\LiveComponent\Attribute\PreReRender',
        'Symfony\UX\TwigComponent\Attribute\ExposeInTemplate',
        'Symfony\UX\TwigComponent\Attribute\PostMount',
        'Symfony\UX\TwigComponent\Attribute\PreMount',
    ];

    /** Those that make the method's class a service. */
    private const array SERVICE_METHODS = ['Symfony\Component\Console\Attribute\AsCommand', 'Symfony\Component\EventDispatcher\Attribute\AsEventListener', 'Symfony\Component\Messenger\Attribute\AsMessageHandler'];

    /** The attributes of a class Symfony builds. */
    private const array SERVICES = [
        ...self::SERVICE_METHODS,
        'Symfony\Component\HttpKernel\Attribute\AsController',
        'Symfony\Component\Scheduler\Attribute\AsCronTask',
        'Symfony\Component\Scheduler\Attribute\AsPeriodicTask',
        'Symfony\Component\Scheduler\Attribute\AsSchedule',
        self::TWIG_COMPONENT,
    ];

    /** The attributes of a class or a property whose arguments name methods of the class. */
    private const array NAMING = [
        'Symfony\Component\DependencyInjection\Attribute\Autoconfigure',
        'Symfony\Component\Messenger\Attribute\AsMessageHandler',
        'Symfony\Component\Scheduler\Attribute\AsCronTask',
        'Symfony\Component\Scheduler\Attribute\AsPeriodicTask',
        'Symfony\Component\Validator\Constraints\Callback',
        'Symfony\UX\LiveComponent\Attribute\LiveProp',
        'Symfony\UX\TwigComponent\Attribute\ExposeInTemplate',
        self::TWIG_COMPONENT,
    ];

    private const string TWIG_COMPONENT = 'Symfony\UX\TwigComponent\Attribute\AsTwigComponent';

    private const string CONSOLE = 'Symfony\Component\Console\Attribute\\';

    /** The attributes of a parameter whose class Symfony builds from a request. */
    private const array PAYLOADS = ['Symfony\Component\HttpKernel\Attribute\MapRequestPayload', 'Symfony\Component\HttpKernel\Attribute\MapQueryString'];

    /** The attributes of a parameter that asks for tagged services. */
    private const array TAGGED = [
        'Symfony\Component\DependencyInjection\Attribute\AutowireIterator',
        'Symfony\Component\DependencyInjection\Attribute\AutowireLocator',
        'Symfony\Component\DependencyInjection\Attribute\TaggedIterator',
        'Symfony\Component\DependencyInjection\Attribute\TaggedLocator',
    ];

    /** The usual names of listeners to the kernel's and the console's events. */
    private const array LISTENERS = ['onKernelRequest', 'onKernelException', 'onKernelController', 'onKernelControllerArguments', 'onKernelView', 'onKernelResponse', 'onKernelFinishRequest', 'onKernelTerminate', 'onConsoleError', 'onConsoleCommand', 'onConsoleSignal', 'onConsoleTerminate'];

    private const array ACCESSORS = ['get', 'set', 'is', 'has', 'can', 'add', 'remove'];

    public function __construct(
        private Settings $settings,
    ) {
    }

    public function mark(Roots $roots): void
    {
        $project = $roots->project;
        foreach ($project->classes as $class => $metadata) {
            if ($roots->has($metadata->attributes, self::SERVICES) || $project->is($class, 'Symfony\Component\HttpKernel\Bundle\Bundle')) {
                $roots->method($class, '__construct');
            }
            if ($roots->has($metadata->attributes, ['Symfony\Component\EventDispatcher\Attribute\AsEventListener'])) {
                foreach (array_keys($project->methods[$class] ?? []) as $method) {
                    $roots->method($class, $method);
                }
            }
            if ($roots->has($metadata->attributes, [self::TWIG_COMPONENT])) {
                $roots->method($class, 'mount');
                Twig::markObject($roots, $class);
            }
            $this->markNamed($roots, $class, $metadata->attributes);

            if ($project->is($class, 'Symfony\Component\EventDispatcher\EventSubscriberInterface') && isset($project->methods[$class]['getsubscribedevents'])) {
                Doctrine::markNamedIn($roots, $class);
            }
            foreach (self::LISTENERS as $listener) {
                if (isset($project->methods[$class][strtolower($listener)])) {
                    $roots->method($class, $listener);
                }
            }
            foreach ($project->methods[$class] ?? [] as $name => $method) {
                $this->markMethod($roots, $class, $name, $method);
            }
            foreach ($project->properties[$class] ?? [] as $name => $property) {
                $exchanged = $roots->has($property->attributes, ['Symfony\UX\LiveComponent\Attribute\LiveProp', self::CONSOLE.'Argument', self::CONSOLE.'Option', self::CONSOLE.'MapInput']);
                $roots->property(
                    $class,
                    $name,
                    $exchanged || $roots->has($property->attributes, ['Symfony\UX\TwigComponent\Attribute\ExposeInTemplate']),
                    $exchanged || $roots->has($property->attributes, ['Symfony\Contracts\Service\Attribute\Required']),
                );
                $this->markNamed($roots, $class, $property->attributes);
            }
        }
        foreach ($this->settings->containerXmlPaths as $container) {
            $this->markContainer($roots, $container);
        }
        $this->markConfiguration($roots, $this->settings->configDir ?? 'config');
    }

    /** What Symfony's PropertyAccess may use of a form's data: its accessors, its public properties and its constructor. */
    public static function markFormData(Roots $roots, string $class): void
    {
        $roots->method($class, '__construct');
        foreach (Visible::methods($roots->project, strtolower($class)) as $name => $method) {
            foreach (self::ACCESSORS as $prefix) {
                if (str_starts_with($name, $prefix) && ctype_upper($method->originalName[\strlen($prefix)] ?? '')) {
                    $roots->method($class, $name);
                }
            }
        }
        foreach (array_keys(Visible::properties($roots->project, strtolower($class))) as $property) {
            $roots->property($class, $property);
        }
    }

    /**
     * @param list<AttributeMetadata> $attributes
     */
    private function markNamed(Roots $roots, string $class, array $attributes): void
    {
        foreach ($roots->attributes($attributes, self::NAMING) as $attribute) {
            foreach ($attribute->arguments as $argument) {
                $roots->methodsNamedIn($class, $argument->valueType);
            }
        }
    }

    private function markMethod(Roots $roots, string $class, string $name, FunctionLikeMetadata $method): void
    {
        if ($roots->has($method->attributes, self::CALLED)) {
            $roots->method($class, $name);
        }
        if ($roots->has($method->attributes, self::SERVICE_METHODS)) {
            $roots->method($class, '__construct');
        }
        foreach ($method->parameters as $parameter) {
            if ([] === $parameter->attributes) {
                continue;
            }
            $classes = Visible::classes($parameter->type ?? $parameter->declaredType);
            foreach ($roots->attributes($parameter->attributes, self::PAYLOADS) as $attribute) {
                $type = $attribute->getArgument(\PHP_INT_MAX, 'type')?->valueType;
                $this->markPayload($roots, [...$classes, ...null === $type ? [] : Types::strings($type)]);
            }
            if ($roots->has($parameter->attributes, [self::CONSOLE.'Argument', self::CONSOLE.'Option'])) {
                foreach ($classes as $enum) {
                    $roots->every(MemberKind::EnumCase, $enum);
                }
            }
            foreach ($roots->attributes($parameter->attributes, self::TAGGED) as $attribute) {
                $this->markTagged($roots, $attribute);
            }
            foreach ($roots->attributes($parameter->attributes, ['Symfony\Component\DependencyInjection\Attribute\AutowireCallable']) as $attribute) {
                $service = $attribute->getArgument(\PHP_INT_MAX, 'service')?->valueType;
                foreach (null === $service ? [] : Types::strings($service) as $called) {
                    $roots->methodsNamedIn($called, $attribute->getArgument(\PHP_INT_MAX, 'method')?->valueType);
                }
            }
        }
    }

    /** Which services have the tag is not looked up: the method counts as used in every class that has it. */
    private function markTagged(Roots $roots, AttributeMetadata $attribute): void
    {
        $methods = ['getDefaultPriority'];
        foreach (['defaultIndexMethod', 'defaultPriorityMethod'] as $argument) {
            $type = $attribute->getArgument(\PHP_INT_MAX, $argument)?->valueType;
            $methods = [...$methods, ...null === $type ? [] : Types::strings($type)];
        }
        foreach (array_keys($roots->project->methods) as $class) {
            foreach ($methods as $method) {
                $roots->method($class, $method);
            }
        }
    }

    /**
     * The objects the serializer builds, and those it nests in them.
     *
     * @param list<string> $classes
     */
    private function markPayload(Roots $roots, array $classes): void
    {
        $project = $roots->project;
        $seen = [];
        while (null !== $class = array_pop($classes)) {
            $class = strtolower($class);
            if (isset($seen[$class]) || !isset($project->classes[$class])) {
                continue;
            }
            $seen[$class] = true;
            $roots->method($class, '__construct');
            foreach (Visible::methods($project, $class) as $name => $method) {
                if ('__construct' === $name || 1 === preg_match('/^(set|add|remove)./', $name)) {
                    $roots->method($class, $name);
                    foreach ($method->parameters as $parameter) {
                        $classes = [...$classes, ...Visible::classes($parameter->type ?? $parameter->declaredType)];
                    }
                }
            }
            foreach (Visible::properties($project, $class) as $name => $property) {
                $roots->property($class, $name, read: false);
                $classes = [...$classes, ...Visible::classes($property->type ?? $property->declaredType)];
            }
        }
    }

    /** The constructors, calls and factories of the compiled container's services. */
    private function markContainer(Roots $roots, string $file): void
    {
        $document = new \DOMDocument();
        if (!is_file($file) || !@$document->load($file)) {
            throw new \RuntimeException(\sprintf('The Symfony container %s cannot be read: warm the cache up, or fix the path in the mago.toml.', $file));
        }
        $services = iterator_to_array($document->getElementsByTagName('service'), false);
        $classes = [];
        foreach ($services as $service) {
            $classes[$service->getAttribute('id')] = $service->getAttribute('class');
        }
        foreach ($services as $service) {
            $class = $service->getAttribute('class');
            $children = ['call' => [], 'factory' => [], 'tag' => []];
            foreach ($service->childNodes as $child) {
                if ($child instanceof \DOMElement && isset($children[$child->localName])) {
                    $children[$child->localName][] = $child;
                }
            }
            $tags = array_map(static fn (\DOMElement $tag): string => $tag->getAttribute('name'), $children['tag']);
            if ('true' === $service->getAttribute('abstract') || 'true' === $service->getAttribute('synthetic') || [] !== array_intersect($tags, ['container.error', 'container.excluded'])) {
                continue;
            }
            $roots->method($class, '' === $service->getAttribute('constructor') ? '__construct' : $service->getAttribute('constructor'));
            foreach ($children['call'] as $call) {
                $roots->method($class, $call->getAttribute('method'));
            }
            foreach ($children['tag'] as $tag) {
                // Tags name the methods to call: a listener's `method`, or the event for Doctrine's.
                $roots->method($class, $tag->getAttribute('method'));
                if ('doctrine.event_listener' === $tag->getAttribute('name')) {
                    $roots->method($class, $tag->getAttribute('event'));
                }
            }
            foreach ($children['factory'] as $factory) {
                $roots->method('' === $factory->getAttribute('class') ? $classes[$factory->getAttribute('service')] ?? '' : $factory->getAttribute('class'), $factory->getAttribute('method'));
            }
        }
    }

    /** The `!php/const` and `!php/enum` of the YAML files. */
    private function markConfiguration(Roots $roots, string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (!\in_array($file->getExtension(), ['yaml', 'yml'], true)) {
                continue;
            }
            preg_match_all('~!php/(?:const|enum) \\\\?([\w\\\\]+)::(\w+)~', (string) file_get_contents($file->getPathname()), $constants, \PREG_SET_ORDER);
            foreach ($constants as [, $class, $constant]) {
                $roots->constant($class, $constant);
            }
        }
    }
}
