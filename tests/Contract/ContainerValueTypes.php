<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Contract;

use Componenta\Config\ContainerEntry;
use Componenta\Config\ContainerValue;
use DateTimeImmutable;
use DateTimeInterface;
use stdClass;

use function PHPStan\Testing\assertType;

function verifyContainerTypes(ContainerValue $container, string $key): void
{
    assertType('mixed', $container->get(DateTimeImmutable::class));
    assertType('mixed', $container->get($key));
    assertType('DateTimeImmutable', $container->service(DateTimeImmutable::class));
    assertType('DateTimeInterface', $container->service(DateTimeInterface::class, null));
    assertType('stdClass', $container->service(DateTimeInterface::class, stdClass::class));
    assertType('object', $container->service($key));
    assertType('DateTimeInterface', $container->service($key, DateTimeInterface::class));
    assertType('mixed', $container->find(DateTimeInterface::class));
    assertType('DateTimeInterface|null', $container->findService(DateTimeInterface::class));
    assertType('object|null', $container->findService($key));
    assertType('DateTimeInterface|null', $container->findService($key, DateTimeInterface::class));
    assertType('Componenta\Config\ContainerEntry', $container->lazyService(ContainerEntry::class));
    assertType('Componenta\Config\ContainerEntry', $container->lazyService($key, ContainerEntry::class));
    assertType('object', $container->lazyService($key));
    assertType('Componenta\Config\ContainerEntry|null', $container->findLazyService(ContainerEntry::class));
    assertType('Componenta\Config\ContainerEntry|null', $container->findLazyService($key, ContainerEntry::class));
    assertType('object|null', $container->findLazyService($key));
}
