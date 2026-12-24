<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Contract;

use Componenta\Config\Tests\Support\MutationCoverage;
use Pest\Mutate\Support\StreamWrapper;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use Symfony\Component\Process\Process;

test('mutation workers inherit the selected PHP configuration', function (): void {
    $active = getenv('PEST_MUTATION_TESTING') !== false;
    if ($active) {
        StreamWrapper::disable();
    }
    $ini = tempnam(sys_get_temp_dir(), 'mutation-ini-');
    if ($ini === false) {
        throw new \RuntimeException('Cannot create PHP configuration fixture.');
    }
    try {
        file_put_contents($ini, "precision=9\nopcache.enable_cli=0\n");
        $root = dirname(__DIR__, 2);
        $vendor = is_file($root . '/vendor/autoload.php') ? $root . '/vendor' : dirname($root) . '/var-export/vendor';
        $script = 'require ' . var_export($vendor . '/autoload.php', true) . ';'
            . 'require ' . var_export($root . '/tests/Support/MutationRuntime.php', true) . ';'
            . '$command = Componenta\\Config\\Tests\\Support\\MutationRuntime::command();'
            . '$process = new Symfony\\Component\\Process\\Process([...$command, "-r", \'echo ini_get("precision");\']);'
            . '$process->run(); echo $process->getOutput(); exit($process->getExitCode());';
        $process = new Process([PHP_BINARY, '-c', $ini, '-r', $script], $root, [
            'PHP_INI_SCAN_DIR' => '',
            'PEST_MUTATION_TESTING' => false,
            'PEST_MUTATION_FILE' => false,
            'XDEBUG_MODE' => 'off',
        ]);
        $process->run();

        expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
            ->and(trim($process->getOutput()))->toBe('9');
    } finally {
        unlink($ini);
        if ($active) {
            StreamWrapper::enable();
        }
    }
});

test('mutation selectors group sparse test indexes without covering unexecuted lines', function (): void {
    $data = new ProcessedCodeCoverageData();
    $data->setTestIds([3 => 'First::one', 8 => 'First::two', 12 => 'Second::one']);
    $data->setLineCoverage(['Config.php' => [10 => [3 => 1, 8 => 2], 11 => [], 12 => null, 13 => [12 => 1]]]);

    MutationCoverage::selectTestClasses($data);

    expect($data->testIds())->toBe(['First::', 'Second::'])
        ->and($data->lineCoverage())->toBe(['Config.php' => [10 => [0 => 1], 11 => [], 12 => null, 13 => [1 => 1]]]);
});
