<?php

declare(strict_types=1);

namespace Componenta\Config;

enum ValueType: string
{
    case Int = 'int';
    case String = 'string';
    case Float = 'float';
    case Bool = 'bool';
    case Array = 'array';
    case Mixed = 'mixed';
}
