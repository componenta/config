<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Runtime;

use Componenta\Config\ConfigPath;
use Componenta\Config\Environment;
use Componenta\Config\Exception\ConfigException;
use Componenta\Config\Exception\InvalidConfigArgumentException;
use Componenta\Config\Exception\InvalidConfigValueException;
use Componenta\Config\ValueType;
use stdClass;

it('reads an environment key as the requested value type', function (): void {
    $environment = new Environment([
        'DATABASE_PORT' => '5432',
        'VERSION' => 42,
        'RATE' => '1.25',
        'DEBUG' => 'off',
        'TAGS' => 'blue',
    ]);

    expect($environment->readAs(new ConfigPath('database.port'), ValueType::Int))->toBe(5432)
        ->and($environment->readAs('VERSION', ValueType::String))->toBe('42')
        ->and($environment->readAs('RATE', ValueType::Float))->toBe(1.25)
        ->and($environment->readAs('DEBUG', ValueType::Bool))->toBe(false)
        ->and($environment->readAs('TAGS', ValueType::Array))->toBe(['blue'])
        ->and($environment->readAs('DATABASE_PORT', ValueType::Mixed))->toBe('5432');
});

it('distinguishes a stored null from a missing environment key when reading by type', function (): void {
    $environment = new Environment(['PRESENT' => null]);

    expect($environment->readAs('PRESENT', ValueType::Mixed))->toBeNull()
        ->and(fn() => $environment->readAs('MISSING', ValueType::Mixed))
        ->toThrow(ConfigException::class, "Configuration key 'MISSING' is missing");
});

it('reports failed conversions using the normalized environment key', function (): void {
    $environment = new Environment(['DATABASE_PORT' => 'invalid']);

    expect(fn() => $environment->readAs(new ConfigPath('database.port'), ValueType::Int))
        ->toThrow(InvalidConfigValueException::class, "Cannot convert configuration key 'DATABASE_PORT' to int (got string)");
});

it('reads literal and ConfigPath environment names', function (): void {
    $environment = new Environment([
        'APP_NAME' => 'Componenta',
        'DATABASE_HOST' => 'localhost',
    ]);

    expect($environment->string('APP_NAME'))->toBe('Componenta')
        ->and($environment->string(new ConfigPath('database.host')))->toBe('localhost');
});

it('rejects invalid environment snapshot keys', function (): void {
    expect(fn() => new Environment([0 => 'value']))
        ->toThrow(InvalidConfigArgumentException::class, 'non-empty strings')
        ->and(fn() => new Environment(['' => 'value']))
        ->toThrow(InvalidConfigArgumentException::class, 'non-empty strings');
});

it('supports defaults and required lookup', function (): void {
    $environment = new Environment([]);

    expect($environment->get('MISSING', 'fallback'))->toBe('fallback')
        ->and(fn() => $environment->get('MISSING'))
        ->toThrow(ConfigException::class);
});

it('matches environment values with optional strict comparison', function (): void {
    $environment = new Environment([
        'APP_ENV' => 'production',
        'FEATURE_FLAG' => '1',
        'DATABASE_HOST' => 'localhost',
    ]);

    expect($environment->match('APP_ENV', 'production'))->toBeTrue()
        ->and($environment->match('FEATURE_FLAG', true))->toBeTrue()
        ->and($environment->match('FEATURE_FLAG', true, strict: true))->toBeFalse()
        ->and($environment->match(new ConfigPath('database.host'), 'localhost'))->toBeTrue()
        ->and($environment->match('MISSING', 'fallback', default: 'fallback'))->toBeTrue()
        ->and(fn() => $environment->match('MISSING', 'value'))
        ->toThrow(ConfigException::class);
});

it('provides typed accessors and rejects ambiguous booleans', function (): void {
    $environment = new Environment([
        'PORT' => '3306',
        'RATE' => '0.5',
        'ENABLED' => 'true',
        'HOSTS' => 'a, b',
        'INVALID' => 'maybe',
    ]);

    expect($environment->int('PORT'))->toBe(3306)
        ->and($environment->float('RATE'))->toBe(0.5)
        ->and($environment->bool('ENABLED'))->toBeTrue()
        ->and($environment->array('HOSTS'))->toBe(['a', 'b'])
        ->and(fn() => $environment->bool('INVALID'))
        ->toThrow(InvalidConfigValueException::class);
});

it('filters values by prefix', function (): void {
    $environment = new Environment([
        'DB_HOST' => 'localhost',
        'DB_PORT' => '3306',
        'APP_NAME' => 'Componenta',
    ]);

    expect($environment->prefix('DB_'))->toBe([
        'DB_HOST' => 'localhost',
        'DB_PORT' => '3306',
    ])->and($environment->prefix('DB_', removePrefix: true))->toBe([
        'HOST' => 'localhost',
        'PORT' => '3306',
    ]);
});

it('preserves string keys and converts canonical integer suffixes when stripping a prefix', function (): void {
    $value = new stdClass();
    $environment = new Environment([
        'ITEM_0' => $value,
        'ITEM_1' => 'one',
        'ITEM_01' => 'zero padded',
        'ITEM_NAME' => 'name',
        'OTHER_0' => 'unrelated',
    ]);

    expect($environment->prefix('ITEM_'))->toBe([
        'ITEM_0' => $value,
        'ITEM_1' => 'one',
        'ITEM_01' => 'zero padded',
        'ITEM_NAME' => 'name',
    ])->and($environment->prefix('ITEM_', removePrefix: true))->toBe([
        0 => $value,
        1 => 'one',
        '01' => 'zero padded',
        'NAME' => 'name',
    ]);
});

it('takes a deterministic snapshot of process server and env data', function (): void {
    $key = 'COMPONENTA_CONFIG_GLOBAL_' . bin2hex(random_bytes(4));

    putenv($key . '=native');
    $_SERVER[$key] = 'server';
    $_ENV[$key] = 'env';

    try {
        expect(Environment::fromGlobals([$key])->toArray())->toBe([$key => 'env']);
    } finally {
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);
    }
});

it('supports collection helpers', function (): void {
    $environment = new Environment(['A' => '1', 'B' => '2']);

    expect($environment->keys())->toBe(['A', 'B'])
        ->and($environment->count())->toBe(2)
        ->and($environment->isEmpty())->toBeFalse()
        ->and(iterator_to_array($environment))->toBe(['A' => '1', 'B' => '2'])
        ->and($environment->toArray())->toBe(['A' => '1', 'B' => '2']);
});
