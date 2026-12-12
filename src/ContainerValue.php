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
}
