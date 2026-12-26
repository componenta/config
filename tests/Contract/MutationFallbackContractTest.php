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
            . '$status = (require getenv("PEST_MUTATION_FILE")) === 42 ? 0 : 1;'
            . 'require $argv[3]; Componenta\\Config\\Tests\\Support\\MutationFallback::recordCompletedRun(1, $status); exit($status);';
        $fallback = new MutationFallback([
            PHP_BINARY, '-r', $script, $source, $expected === null ? 'failed' : 'ready',
            dirname(__DIR__, 2) . '/vendor/autoload.php',
        ], __DIR__);

        if ($expected === null) {
            expect(fn() => $fallback->notify(new Uncovered($test)))
                ->toThrow(\RuntimeException::class, 'Fixture initialization failed');
            expect($test->result())->toBe(MutationTestResult::Uncovered);
            return;
        }

        $fallback->notify(new Uncovered($test));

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
    'worker exits before executing a test' => [42, null],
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
