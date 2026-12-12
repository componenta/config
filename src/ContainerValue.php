<?php

declare(strict_types=1);

namespace Componenta\Config;

use Componenta\Config\Exception\InvalidContainerValueException;
use Componenta\Stdlib\DefaultValue;
use Psr\Container\ContainerInterface;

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

    /**
     * @template TId of string
     * @template T of object
     * @param TId $id
     * @param class-string<T>|DefaultValue|null $type
     * @return ($type is null ? (TId is class-string ? new<TId> : mixed) : ($type is DefaultValue ? mixed : T))
     */
    public function get(string $id, string|DefaultValue|null $type = null): mixed
    {
        $service = $this->container->get($id);

        if ($type === DefaultValue::None) {
            return $service;
        }

        if ($type === null) {
            // A matching service needs no autoload. On a miss, class_exists also
            // loads interfaces and enums, and the loader may register an alias.
            if ($service instanceof $id || (!class_exists($id) && !interface_exists($id, false))) {
                return $service;
            }

            $type = $id;
        }

        if (!$service instanceof $type) {
            throw InvalidContainerValueException::forService($id, $type, $service);
        }

        return $service;
    }

    /**
     * @template TId of string
     * @template T of object
     * @param TId $id
     * @param class-string<T>|DefaultValue|null $type
     * @return ($default is null ? ($type is null ? (TId is class-string ? new<TId>|null : mixed) : ($type is DefaultValue ? mixed : T|null)) : mixed)
     */
    public function find(string $id, mixed $default = null, string|DefaultValue|null $type = null): mixed
    {
        if ($this->container->has($id)) {
            $type ??= $default instanceof ContainerEntry ? $default->type : null;

            return $this->get($id, $type);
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
}
