<?php

declare(strict_types=1);

namespace Componenta\Config;

use Componenta\Stdlib\DefaultValue;

final readonly class ConfigEntry
{
    public function __construct(
        public int|string|ConfigPath $key,
        public mixed $default = DefaultValue::None,
    ) {}

    public function resolve(Config $config): mixed
    {
        return $config->get($this->key, $this->default);
    }
}
