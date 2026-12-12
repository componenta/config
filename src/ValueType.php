<?php

declare(strict_types=1);

namespace Componenta\Config;

use Componenta\Config\Exception\InvalidConfigValueException;
use Componenta\Config\Internal\TypeConverter;

enum ValueType: string
{
    case Int = 'int';
    case String = 'string';
    case Float = 'float';
    case Bool = 'bool';
    case Array = 'array';
    case Mixed = 'mixed';

    /**
     * Convert a resolved value. The key identifies it in conversion errors.
     *
     * @return ($this is self::Int ? int :
     *     ($this is self::String ? string :
     *     ($this is self::Float ? float :
     *     ($this is self::Bool ? bool :
     *     ($this is self::Array ? array<array-key, mixed> : mixed)))))
     */
    public function convert(mixed $value, string $key): mixed
    {
        if ($this === self::Mixed) {
            return $value;
        }

        return match ($this) {
            self::Int => TypeConverter::toInt($value),
            self::String => TypeConverter::toString($value),
            self::Float => TypeConverter::toFloat($value),
            self::Bool => TypeConverter::toBool($value),
            self::Array => TypeConverter::toArray($value),
        } ?? throw InvalidConfigValueException::cannotConvert($key, $this->value, $value);
    }
}
