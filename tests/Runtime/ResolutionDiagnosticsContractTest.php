<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Runtime;

use Componenta\Config\Config;
use Componenta\Config\ConfigEntry;
use Componenta\Config\ConfigPath;
use Componenta\Config\Environment;
use Componenta\Config\EnvironmentEntry;
use Componenta\Config\Exception\ConfigResolutionException;
use Componenta\Config\Exception\InvalidConfigValueException;
use Componenta\Config\LazyValue;
use Fiber;

test('cycle diagnostics contain only the repeating portion of a nested lookup', function (): void {
    $config = new Config([
        'entry' => new ConfigEntry('first'),
        'first' => new ConfigEntry('second'),
        'second' => new ConfigEntry('first'),
    ], new Environment([]));

    try {
        $config->get('entry');
        \PHPUnit\Framework\Assert::fail('A cyclic configuration must fail.');
    } catch (ConfigResolutionException $exception) {
        expect($exception->path)->toBe(['first', 'second', 'first'])
            ->and($exception->getMessage())->toBe('Circular configuration resolution detected: first -> second -> first.');
    }
});

test('a scalar fallback cannot hide a cycle through the same missing key', function (
    int|string|ConfigPath $key,
    int|string|ConfigPath $reference,
    string $cycle,
): void {
    $config = new Config([], new Environment([]));
    $fallback = new ConfigEntry($reference, 0);

    expect(fn() => $config->get($key, $fallback))
        ->toThrow(ConfigResolutionException::class, 'Circular configuration resolution detected: ' . $cycle . '.')
        ->and($config->get($key, 0))->toBe(0);
})->with([
    'literal' => ['missing', 'missing', 'missing -> missing'],
    'integer and decimal string' => [7, '7', '7 -> 7'],
    'single path segment and literal' => [new ConfigPath('missing'), 'missing', 'missing -> missing'],
]);

test('a dotted literal can reference the path with the same spelling and then a different path', function (): void {
    $config = new Config([
        'app.name' => new ConfigEntry(new ConfigPath('app.name')),
        'app' => ['name' => new ConfigEntry(new ConfigPath('site.title'))],
        'site' => ['title' => 'Example'],
    ], new Environment([]));

    expect($config->get('app.name'))->toBe('Example');
});

test('scalar reads preserve the active lookup of a suspended Fiber', function (): void {
    $config = new Config(['enabled' => true], new Environment([]));
    $fallback = new LazyValue(static function (Config $current): bool {
        Fiber::suspend();

        return $current->bool('enabled') && $current->bool('missing', false);
    });
    $reader = new Fiber(static fn(): mixed => $config->get('missing', $fallback));

    $reader->start();

    expect($config->bool('enabled'))->toBeTrue()
        ->and(fn() => $reader->resume())
        ->toThrow(ConfigResolutionException::class, 'Circular configuration resolution detected: missing -> missing.');
});

test('descriptor diagnostics identify a repeated environment entry after a lazy prefix', function (): void {
    $entry = new EnvironmentEntry('LOOP');
    $config = new Config([
        'value' => new LazyValue(static fn(): EnvironmentEntry => $entry),
    ], new Environment(['LOOP' => $entry]));

    try {
        $config->get('value');
        \PHPUnit\Framework\Assert::fail('A repeated descriptor must fail.');
    } catch (ConfigResolutionException $exception) {
        expect($exception->path)->toBe(['EnvironmentEntry', 'EnvironmentEntry'])
            ->and($exception->getMessage())->toBe('Circular descriptor result detected: EnvironmentEntry -> EnvironmentEntry.');
    }
});

test('a descriptor cycle through a ConfigEntry reports the chain and allows a retry', function (bool $stored): void {
    $next = null;
    $lazy = new LazyValue(static function () use (&$next): mixed {
        $result = $next;
        $next = 'recovered';

        return $result;
    }, cache: false);
    $next = new ConfigEntry('other', $lazy);
    $config = new Config($stored ? ['first' => $lazy, 'other' => $lazy] : ['first' => $lazy], new Environment([]));

    expect(fn() => $config->get('first'))
        ->toThrow(ConfigResolutionException::class, 'LazyValue -> ConfigEntry -> LazyValue')
        ->and($config->get('first'))->toBe('recovered');
})->with(['stored value' => true, 'default value' => false]);

test('recursive defaults report a string path including numeric array keys', function (): void {
    $recursive = [];
    $recursive['again'] = &$recursive;
    $config = new Config([], new Environment([]));

    try {
        $config->get('missing', [8 => $recursive]);
        \PHPUnit\Framework\Assert::fail('A recursive default must fail.');
    } catch (ConfigResolutionException $exception) {
        expect($exception->path)->toBe(['default', '8', 'again', 'again'])
            ->and($exception->getMessage())->toBe('Circular configuration array detected at default.8.again.again.');
    }
});

test('array defaults still detect a cycle when a lazy value replaces the active reference with a scalar', function (): void {
    $branch = [];
    $branch['change'] = new LazyValue(static function () use (&$branch): string {
        $branch = 'replaced';

        return 'ready';
    });
    $branch['self'] = &$branch;
    $config = new Config([], new Environment([]));

    try {
        $config->array('missing', ['branch' => &$branch]);
        \PHPUnit\Framework\Assert::fail('A recursive default must fail.');
    } catch (ConfigResolutionException $exception) {
        expect($exception->path)->toBe(['default', 'branch', 'self'])
            ->and($exception->getMessage())->toBe('Circular configuration array detected at default.branch.self.');
    }
});

test('a ConfigEntry keeps active array references when a lazy value replaces a branch', function (
    bool $stored,
    string $path,
): void {
    $branch = [];
    $lazy = new LazyValue(static function () use (&$branch): array {
        $branch = 'replaced';

        return ['self' => &$branch];
    });
    $branch = ['via' => new ConfigEntry('other', $lazy)];
    $default = ['branch' => &$branch];
    $config = new Config($stored ? ['other' => $lazy] : [], new Environment([]));

    expect(fn() => $config->array('missing', $default))
        ->toThrow(ConfigResolutionException::class, 'Circular configuration array detected at ' . $path . '.')
        ->and($config->array('missing', $default))->toBe(['branch' => 'replaced']);
})->with([
    'stored value' => [true, 'other.self'],
    'default value' => [false, 'default.self'],
]);

test('typed accessors preserve numeric and nested keys in conversion errors', function (
    string $accessor,
    int|ConfigPath $key,
): void {
    $config = new Config([7 => [], 'nested' => ['value' => []]], new Environment([]));

    try {
        $config->$accessor($key);
        \PHPUnit\Framework\Assert::fail('An array cannot be converted to a scalar.');
    } catch (InvalidConfigValueException $exception) {
        expect($exception->key)->toBe($key instanceof ConfigPath ? 'nested.value' : '7')
            ->and($exception->expectedType)->toBe($accessor)
            ->and($exception->actualType)->toBe('array');
    }
})->with(['string', 'int', 'float', 'bool'])->with([7, new ConfigPath('nested.value')]);
