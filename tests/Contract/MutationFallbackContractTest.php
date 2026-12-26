<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Contract;

use Componenta\Config\Tests\Support\MutationFallback;
use Pest\Mutate\Event\Events\Test\Outcome\Uncovered;
use Pest\Mutate\Mutation;
use Pest\Mutate\MutationTest;
use Pest\Mutate\Support\MutationTestResult;
use Pest\Mutate\Support\StreamWrapper;
use Symfony\Component\Finder\SplFileInfo;

test('uncovered mutations receive the outcome of a real fallback process', function (
    int $replacementValue,
    ?MutationTestResult $expected,
    string $mode = 'ready',
    bool $prime = false,
    ?string $diagnostic = null,
): void {
    $mutationActive = getenv('PEST_MUTATION_TESTING') !== false;
    if ($mutationActive) {
        StreamWrapper::disable();
    }
    $source = tempnam(sys_get_temp_dir(), 'mutation-original-');
    $replacement = tempnam(sys_get_temp_dir(), 'mutation-replacement-');
    if ($source === false || $replacement === false) {
        throw new \RuntimeException('Cannot create mutation fixtures.');
    }

    try {
        file_put_contents($source, '<?php return 42;');
        file_put_contents($replacement, '<?php return ' . $replacementValue . ';');
        $test = new MutationTest(new Mutation(
            new SplFileInfo($source, '', ''),
            'fallback-contract',
            'fixture',
            1,
            1,
            '',
            $replacement,
        ));
        $test->updateResult(MutationTestResult::Uncovered);
        $script = '$original = getenv("PEST_MUTATION_TESTING");'
            . 'if ($original !== $argv[1]) { throw new RuntimeException("Wrong original file"); }'
            . 'if ($argv[2] === "failed") { fwrite(STDERR, "Fixture initialization failed"); exit(1); }'
            . 'if ($argv[2] === "timeout") { sleep(10); }'
            . '$status = (require getenv("PEST_MUTATION_FILE")) === 42 ? 0 : 1;'
            . 'require $argv[3]; Componenta\\Config\\Tests\\Support\\MutationFallback::recordCompletedRun(1, $status); exit($status);';
        $fallback = new MutationFallback([
            PHP_BINARY, '-r', $script, $source, $mode,
            dirname(__DIR__, 2) . '/vendor/autoload.php',
        ], __DIR__, timeout: $mode === 'timeout' ? 0.25 : 120.0);
        $run = static function () use ($fallback, $test, $prime): void {
            if ($prime) {
                $fallback->prime([$test], 1);
            }
            $fallback->notify(new Uncovered($test));
        };

        if ($diagnostic !== null) {
            expect($run)->toThrow(\RuntimeException::class, $diagnostic);
            expect($test->result())->toBe(MutationTestResult::Uncovered);
            return;
        }

        $run();

        expect($test->result())->toBe($expected);
    } finally {
        unlink($source);
        unlink($replacement);
        if ($mutationActive) {
            StreamWrapper::enable();
        }
    }
})->with([
    'behavior changed' => [41, MutationTestResult::Tested],
    'behavior preserved' => [42, MutationTestResult::Untested],
    'worker exits before executing a test' => [42, null, 'failed', false, 'Fixture initialization failed'],
    'worker times out during direct execution' => [42, null, 'timeout', false, 'before the timeout'],
    'worker times out during batch execution' => [42, null, 'timeout', true, 'before the timeout'],
]);

test('a failing unmodified worker prevents mutation scores from being accepted', function (): void {
    $active = getenv('PEST_MUTATION_TESTING') !== false;
    if ($active) {
        StreamWrapper::disable();
    }
    try {
        $fallback = new MutationFallback(
            [PHP_BINARY, '-r', 'fwrite(STDERR, "CONTROL_FAILURE"); exit(1);'],
            __DIR__,
        );

        expect(fn() => $fallback->verifyControl())->toThrow(\RuntimeException::class, 'CONTROL_FAILURE');
    } finally {
        if ($active) {
            StreamWrapper::enable();
        }
    }
});
