<?php

declare(strict_types=1);

namespace Componenta\Config;

use Componenta\Config\Exception\InvalidConfigArgumentException;
use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Stdlib\DefaultValue;
use Error;
use Psr\Container\ContainerInterface;
use ReflectionClass;

final readonly class ContainerValue implements ContainerInterface
{
    public function __construct(
        public ContainerInterface $container,
        public Config $config,
    ) {}

    public function has(string $id): bool
    {
        return $this->container->has($id);
    }

    public function get(string $id): mixed
    {
        return $this->container->get($id);
    }

    /**
     * @template TId of string
     * @template T of object
     * @param TId $id
     * @param class-string<T>|null $type
     * @return ($type is null ? (TId is class-string ? new<TId> : object) : T)
     */
    public function service(string $id, ?string $type = null): object
    {
        $type ??= $id;
        $service = $this->container->get($id);

        if (!$service instanceof $type) {
            throw InvalidContainerValueException::forService($id, $type, $service);
        }

        return $service;
    }

    /**
     * @template TId of string
     * @template T of object
     * @param TId $id
     * @param class-string<T>|null $type
     * @return ($type is null ? (TId is class-string ? new<TId>|null : object|null) : T|null)
     */
    public function findService(string $id, ?string $type = null): ?object
    {
        return $this->has($id) ? $this->service($id, $type) : null;
    }

    /**
     * @template TId of string
     * @template T of object
     * @param TId $id
     * @param class-string<T>|null $type
     * @return ($type is null ? (TId is class-string ? new<TId> : object) : T)
     */
    public function lazyService(string $id, ?string $type = null): object
    {
        $class = $type ?? $id;
        if (!class_exists($class)) {
            throw new InvalidConfigArgumentException(sprintf(
                'Lazy service "%s" requires a concrete class, "%s" given.',
                $id,
                $class,
            ));
        }

        $reflection = new ReflectionClass($class);
        if (!self::hasLazyState($reflection)) {
            throw new InvalidConfigArgumentException(sprintf(
                'Lazy service "%s" requires a backed instance property on "%s".',
                $id,
                $class,
            ));
        }

        try {
            return $reflection->newLazyProxy(function () use ($id, $reflection): object {
                $class = $reflection->getName();
                $service = $this->service($id, $class);
                if ($service::class !== $class) {
                    throw new InvalidContainerValueException(sprintf(
                        'Lazy service "%s" requires the exact class %s, %s given.',
                        $id,
                        $class,
                        get_debug_type($service),
                    ));
                }

                // A registration can itself be lazy. PHP requires an initialized backing object.
                return $reflection->initializeLazyObject($service);
            });
        } catch (Error $error) {
            throw new InvalidConfigArgumentException(sprintf(
                'Cannot create a lazy proxy for service "%s" of class "%s".',
                $id,
                $class,
            ), previous: $error);
        }
    }

    /**
     * @template TId of string
     * @template T of object
     * @param TId $id
     * @param class-string<T>|null $type
     * @return ($type is null ? (TId is class-string ? new<TId>|null : object|null) : T|null)
     */
    public function findLazyService(string $id, ?string $type = null): ?object
    {
        return $this->has($id) ? $this->lazyService($id, $type) : null;
    }

    public function find(string $id, mixed $default = DefaultValue::None): mixed
    {
        if ($this->has($id)) {
            return $default instanceof ContainerEntry && $default->type !== null
                ? $this->service($id, $default->type)
                : $this->get($id);
        }

        if ($default === DefaultValue::None) {
            return null;
        }

        if ($default instanceof ContainerEntry) {
            return $default->resolve($this);
        }

        if ($default instanceof ConfigEntry) {
            return $default->resolve($this->config);
        }

        if ($default instanceof EnvironmentEntry) {
            return $default->resolve($this->config->environment);
        }

        if ($default instanceof LazyValue) {
            return $default->resolve($this);
        }

        return $default;
    }

    /** @param ReflectionClass<object> $class */
    private static function hasLazyState(ReflectionClass $class): bool
    {
        // PHP skips the initializer entirely for classes without backed properties.
        do {
            foreach ($class->getProperties() as $property) {
                if (!$property->isStatic() && !$property->isVirtual()) {
                    return true;
                }
            }

            // Private properties of a parent are absent from the child reflection.
            $class = $class->getParentClass();
        } while ($class !== false);

        return false;
    }
}
