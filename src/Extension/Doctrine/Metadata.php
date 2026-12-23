<?php

declare(strict_types=1);

namespace MagoMigrate\Extension\Doctrine;

use Doctrine\Common\Annotations\AnnotationException;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\MappingException;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\Mapping\MappingException as PersistenceMappingException;
use Doctrine\Persistence\ObjectManager;

/**
 * The project's mapping, read by the project's own Doctrine as phpstan-doctrine reads it: through the
 * object manager its loader returns, or else from the classes' attributes alone.
 */
final class Metadata
{
    private ObjectManager|ManagerRegistry|null $loaded = null;

    private bool $booted = false;

    /** Reads attributes, over a database that is never opened; null when the project has no Doctrine ORM. */
    private ?EntityManagerInterface $standalone = null;

    /** @var array<string, ClassMetadata<object>|string|null> by lowercase class name: the metadata, why Doctrine rejects it, or null for a class it does not map */
    private array $classes = [];

    public function __construct(
        private readonly ?string $loader,
    ) {
    }

    /**
     * @return ClassMetadata<object>|null null when Doctrine does not map the class, or rejects its mapping
     */
    public function of(string $class): ?ClassMetadata
    {
        $metadata = $this->read($class);

        return $metadata instanceof ClassMetadata ? $metadata : null;
    }

    public function isMapped(string $class): bool
    {
        return null !== $this->read($class);
    }

    /** Why Doctrine rejects the class's mapping. Told by the project's object manager only: without it, the mapping may be elsewhere than in the attributes. */
    public function error(string $class): ?string
    {
        if (null === $this->loader) {
            return null;
        }
        $error = $this->read($class);

        return \is_string($error) ? $error : null;
    }

    /** Whether Doctrine uses PHP 8.4's lazy objects, which leave a class free to be final. */
    public function hasNativeLazyObjects(): bool
    {
        $manager = $this->manager();
        if (!$manager instanceof EntityManagerInterface) {
            return false;
        }
        $configuration = $manager->getConfiguration();

        // @phpstan-ignore function.alreadyNarrowedType (since Doctrine ORM 3.4)
        return method_exists($configuration, 'isNativeLazyObjectsEnabled') && $configuration->isNativeLazyObjectsEnabled();
    }

    /** The project's entity manager that maps the entities of a query; null without a loader. */
    public function managerForDql(string $dql): ?EntityManagerInterface
    {
        $loaded = $this->load();
        if ($loaded instanceof ManagerRegistry) {
            preg_match_all('~\b(?:FROM|UPDATE|DELETE)\s+([\\\\\w]+)~i', (string) preg_replace("~'(?:''|[^'])*'~", "''", $dql), $entities);
            foreach ($entities[1] as $entity) {
                $manager = class_exists($entity) ? $loaded->getManagerForClass($entity) : null;
                if ($manager instanceof EntityManagerInterface) {
                    return $manager;
                }
            }
            $loaded = $loaded->getManager();
        }

        return $loaded instanceof EntityManagerInterface ? $loaded : null;
    }

    /**
     * @return ClassMetadata<object>|string|null
     */
    private function read(string $class): ClassMetadata|string|null
    {
        $key = strtolower(ltrim($class, '\\'));
        if (!\array_key_exists($key, $this->classes)) {
            $this->classes[$key] = $this->readFromDoctrine($class);
        }

        return $this->classes[$key];
    }

    /**
     * @return ClassMetadata<object>|string|null
     */
    private function readFromDoctrine(string $class): ClassMetadata|string|null
    {
        try {
            // Loading a class may fail, on a parent of an optional package for instance.
            if (!class_exists($class)) {
                return null;
            }
            $class = (new \ReflectionClass($class))->getName();
            $manager = $this->manager($class);
            if (null === $manager || $manager->getMetadataFactory()->isTransient($class)) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        try {
            $metadata = $manager->getClassMetadata($class);
        } catch (PersistenceMappingException|MappingException $exception) {
            return $exception->getMessage();
            // @phpstan-ignore class.notFound (Doctrine ORM 2)
        } catch (AnnotationException $exception) {
            // @phpstan-ignore class.notFound (Doctrine ORM 2)
            return $exception->getMessage();
        } catch (\ReflectionException) {
            return null;
        }

        return $metadata instanceof ClassMetadata ? $metadata : null;
    }

    /**
     * @param class-string|null $class
     */
    private function manager(?string $class = null): ?ObjectManager
    {
        $loaded = $this->load();
        if ($loaded instanceof ManagerRegistry) {
            return (null === $class ? null : $loaded->getManagerForClass($class)) ?? $loaded->getManager();
        }

        return $loaded ?? $this->standalone();
    }

    private function load(): ObjectManager|ManagerRegistry|null
    {
        if ($this->booted || null === $this->loader) {
            return $this->loaded;
        }
        $this->booted = true;
        if (!is_file($this->loader)) {
            throw new \RuntimeException(\sprintf('The object manager loader %s does not exist.', $this->loader));
        }

        // The loader boots the application, and anything it prints would break Mago's protocol.
        ob_start();
        try {
            $loaded = (static fn (string $file): mixed => require $file)($this->loader);
        } finally {
            $output = ob_get_clean();
            if (\is_string($output) && '' !== $output) {
                fwrite(\STDERR, $output);
            }
        }
        if (!$loaded instanceof ObjectManager && !$loaded instanceof ManagerRegistry) {
            throw new \RuntimeException(\sprintf('The object manager loader %s returns neither an object manager nor a manager registry.', $this->loader));
        }

        return $this->loaded = $loaded;
    }

    private function standalone(): ?EntityManagerInterface
    {
        if (null !== $this->standalone || !class_exists(EntityManager::class) || !class_exists(AttributeDriver::class)) {
            return $this->standalone;
        }

        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new AttributeDriver([]));
        // @phpstan-ignore function.alreadyNarrowedType (since Doctrine ORM 3.4)
        if (\PHP_VERSION_ID >= 80400 && method_exists($configuration, 'enableNativeLazyObjects')) {
            $configuration->enableNativeLazyObjects(true);
        } else {
            $configuration->setProxyDir(sys_get_temp_dir());
            $configuration->setProxyNamespace('MagoMigrateProxies');
        }

        return $this->standalone = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration), $configuration);
    }
}
