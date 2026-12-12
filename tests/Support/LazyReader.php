<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Support;

class LazyReader
{
    public function __construct(private readonly string $value) {}

    public function read(): string
    {
        return $this->value;
    }
}
