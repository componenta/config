<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Provider;

use Componenta\Config\ConfigFactory;
use Componenta\Config\Environment;
use Componenta\Config\Exception\ConfigException;
use Componenta\Config\Exception\InvalidConfigArgumentException;
use Componenta\Config\FileProvider;
use Componenta\Config\Reader\FileReaderInterface;
use stdClass;

function fileProviderDirectory(): string
{
    $directory = sys_get_temp_dir()
        . '/componenta_config_file_provider_'
        . bin2hex(random_bytes(6));
    mkdir($directory, 0700, true);

    return $directory;
}

function removeFileProviderDirectory(string $directory): void
{
    foreach (glob($directory . '/*') ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }

    rmdir($directory);
}

it('returns one contribution per matched file in lexical order without merging', function (): void {
    $directory = fileProviderDirectory();
    file_put_contents(
        $directory . '/20-second.php',
        '<?php return ["shared" => "php", "php" => true];',
    );
    file_put_contents(
        $directory . '/10-first.json',
        '{"shared":"json","json":true}',
    );

    try {
        $contributions = iterator_to_array(
            (new FileProvider($directory . '/*.{php,json}'))(),
            false,
        );

        expect($contributions)->toBe([
            ['shared' => 'json', 'json' => true],
            ['shared' => 'php', 'php' => true],
        ]);
    } finally {
        removeFileProviderDirectory($directory);
    }
});

it('returns each file once in lexical order across brace alternatives', function (string $pattern): void {
    $directory = fileProviderDirectory();
    file_put_contents($directory . '/c.php', '<?php return ["name" => "c"];');
    file_put_contents($directory . '/a.json', '{"name":"a"}');
    file_put_contents($directory . '/b.php', '<?php return ["name" => "b"];');
    file_put_contents($directory . '/other.php', '<?php return ["name" => "other"];');

    try {
        $provider = new FileProvider($directory . '/' . $pattern);

        expect(iterator_to_array($provider(), false))->toBe([
            ['name' => 'a'],
            ['name' => 'b'],
            ['name' => 'c'],
        ]);
    } finally {
        removeFileProviderDirectory($directory);
    }
})->with([
    'nested' => ['{c,{b,a}}.{php,json}'],
    'overlapping' => ['{c.php,*.json,b.php,a.json}'],
]);

it('loads the matched relative PHP file even when include_path contains the same name', function (): void {
    $cwd = getcwd();
    $includePath = get_include_path();
    if ($cwd === false || $includePath === false) {
        throw new \RuntimeException('Cannot capture the PHP file lookup settings.');
    }

    $directory = fileProviderDirectory();
    $other = fileProviderDirectory();
    try {
        file_put_contents($directory . '/settings.php', '<?php return ["mode" => "local"];');
        file_put_contents($other . '/settings.php', '<?php return ["mode" => "other"];');
        if (!chdir($directory) || set_include_path($other) === false) {
            throw new \RuntimeException('Cannot prepare the PHP file lookup settings.');
        }

        expect(iterator_to_array((new FileProvider('*.php'))(), false))->toBe([['mode' => 'local']]);
    } finally {
        set_include_path($includePath);
        chdir($cwd);
        removeFileProviderDirectory($other);
        removeFileProviderDirectory($directory);
    }
});

it('keeps file override operations in the single global provider fold', function (): void {
    $directory = fileProviderDirectory();
    file_put_contents(
        $directory . '/10-additive.php',
        '<?php return ["sequence" => ["file"]];',
    );
    file_put_contents(
        $directory . '/20-operations.php',
        '<?php return ['
        . '"settings" => \\Componenta\\Config\\ConfigOverride::replace(["strict" => true]), '
        . '"obsolete" => \\Componenta\\Config\\ConfigOverride::remove()];',
    );

    try {
        $composition = (new ConfigFactory())->create(
            new Environment([]),
            static fn(): array => [
                'sequence' => ['base'],
                'settings' => ['legacy' => true],
                'obsolete' => 'value',
            ],
            new FileProvider($directory . '/*.php'),
        );

        expect($composition->config->toArray())->toBe([
            'sequence' => ['base', 'file'],
            'settings' => ['strict' => true],
        ]);
    } finally {
        removeFileProviderDirectory($directory);
    }
});

it('preserves JSON integers beyond the platform range without precision loss', function (): void {
    $directory = fileProviderDirectory();
    $bigInteger = PHP_INT_MAX . '0';
    file_put_contents($directory . '/config.json', '{"id":' . $bigInteger . '}');

    try {
        expect(iterator_to_array(
            (new FileProvider($directory . '/*.json'))(),
            false,
        ))->toBe([
            ['id' => $bigInteger],
        ]);
    } finally {
        removeFileProviderDirectory($directory);
    }
});

it('propagates reader failures while consuming contributions', function (
    string $extension,
    string $contents,
    string $message,
): void {
    $directory = fileProviderDirectory();
    file_put_contents($directory . '/invalid.' . $extension, $contents);

    try {
        expect(fn() => iterator_to_array(
            (new FileProvider($directory . '/*.' . $extension))(),
            false,
        ))->toThrow(ConfigException::class, $message);
    } finally {
        removeFileProviderDirectory($directory);
    }
})->with([
    'non-array PHP result' => ['php', '<?php return "invalid";', 'must return an array'],
    'scalar JSON root' => ['json', '"invalid"', 'object or array'],
    'malformed JSON' => ['json', '{', 'Failed to parse JSON'],
]);

it('rejects matched files without a reader and invalid custom readers', function (): void {
    $directory = fileProviderDirectory();
    file_put_contents($directory . '/config.yaml', "app: test\n");

    try {
        expect(fn() => iterator_to_array(
            (new FileProvider($directory . '/*.yaml'))(),
            false,
        ))->toThrow(
            ConfigException::class,
            'No configuration reader supports',
        )->and(fn() => new FileProvider('*.php', [new stdClass()]))
            ->toThrow(InvalidConfigArgumentException::class, FileReaderInterface::class);
    } finally {
        removeFileProviderDirectory($directory);
    }
});

it('returns no contributions when the pattern matches no files', function (): void {
    $directory = fileProviderDirectory();

    try {
        expect(iterator_to_array(
            (new FileProvider($directory . '/*.php'))(),
            false,
        ))->toBe([]);
    } finally {
        removeFileProviderDirectory($directory);
    }
});

it('rejects invalid glob patterns through the package exception contract', function (): void {
    expect(fn() => new FileProvider(''))->toThrow(
        InvalidConfigArgumentException::class,
        'non-empty',
    )->and(fn() => new FileProvider("invalid\0pattern"))->toThrow(
        InvalidConfigArgumentException::class,
        'null bytes',
    );
});

it('loads supported extensions irrespective of letter case', function (string $filename, string $contents): void {
    $directory = fileProviderDirectory();
    file_put_contents($directory . '/' . $filename, $contents);

    try {
        expect(iterator_to_array((new FileProvider($directory . '/*'))(), false))
            ->toBe([['enabled' => true]]);
    } finally {
        removeFileProviderDirectory($directory);
    }
})->with([
    'PHP' => ['config.PHP', '<?php return ["enabled" => true];'],
    'JSON' => ['config.JsOn', '{"enabled":true}'],
]);

it('accepts an empty contribution from the first supporting custom reader', function (): void {
    $directory = fileProviderDirectory();
    file_put_contents($directory . '/config.php', '<?php return ["unexpected" => true];');
    $reader = new class () implements FileReaderInterface {
        public function readFile(string $file): array
        {
            return [];
        }
    };

    try {
        expect(iterator_to_array((new FileProvider($directory . '/*', [$reader]))(), false))
            ->toBe([[]]);
    } finally {
        removeFileProviderDirectory($directory);
    }
});
