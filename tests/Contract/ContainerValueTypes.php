<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Contract;

use Componenta\Config\ContainerValue;
use Componenta\Stdlib\DefaultValue;
use DateTimeImmutable;
use DateTimeInterface;
use stdClass;

use function PHPStan\Testing\assertType;

function verifyContainerTypes(ContainerValue $container, string $key): void
{
    assertType('DateTimeImmutable', $container->get(DateTimeImmutable::class));
    assertType('DateTimeInterface', $container->get(DateTimeInterface::class, null));
    assertType('stdClass', $container->get(DateTimeInterface::class, stdClass::class));
    assertType('mixed', $container->get(DateTimeInterface::class, DefaultValue::None));
    assertType('mixed', $container->get('app.clock'));
    assertType('mixed', $container->get($key));
    assertType('DateTimeInterface', $container->get($key, DateTimeInterface::class));
    assertType('DateTimeInterface|null', $container->find(DateTimeInterface::class));
    assertType('mixed', $container->find(DateTimeInterface::class, new stdClass()));
    assertType('DateTimeInterface|null', $container->find($key, type: DateTimeInterface::class));
}
