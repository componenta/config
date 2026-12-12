<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Runtime;

use Componenta\Config\Exception\InvalidConfigValueException;
use Componenta\Config\ValueType;

it('converts an already resolved value to the requested type', function (
    ValueType $type,
    mixed $input,
    mixed $expected,
): void {
    expect($type->convert($input, 'value'))->toBe($expected);
})->with([
    'integer zero' => [ValueType::Int, ' 0 ', 0],
    'string' => [ValueType::String, 42, '42'],
    'float' => [ValueType::Float, '1.25', 1.25],
    'boolean false' => [ValueType::Bool, 'off', false],
    'comma separated values' => [ValueType::Array, 'a, b', ['a', 'b']],
    'null as an array' => [ValueType::Array, null, []],
    'null as mixed' => [ValueType::Mixed, null, null],
]);

it('reports the supplied key and both types when conversion fails', function (): void {
    expect(fn() => ValueType::Int->convert('bad', 'database.port'))
        ->toThrow(InvalidConfigValueException::class, "Cannot convert configuration key 'database.port' to int (got string)");
});
