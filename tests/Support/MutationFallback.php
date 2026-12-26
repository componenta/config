<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Support;

use Pest\Mutate\Event\Events\Test\Outcome\Uncovered;
use Pest\Mutate\Event\Events\Test\Outcome\UncoveredSubscriber;
use Pest\Mutate\MutationTest;
use Pest\Mutate\Support\MutationTestResult;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class MutationFallback implements UncoveredSubscriber
{
    private const string WORKER_TOKEN = 'COMPONENTA_CONFIG_FALLBACK_TOKEN';

    /** @var array<string,MutationTestResult> */
    private array $primed = [];
    /** @param list<string> $command */
    public function __construct(
        private readonly array $command,
        private readonly string $directory,
        private readonly float $timeout = 120.0,
        private readonly ?string $reportDirectory = null,
    ) {}

    public function verifyControl(): void
    {
        [$process, $token] = $this->process(null);
        $process->run();
        $this->report('control', $process);
        if (!$process->isSuccessful()) {
            throw new \RuntimeException('Unmodified mutation worker failed: ' . $process->getOutput() . $process->getErrorOutput());
        }
        $this->requireCompletedRun($process, $token);
    }

    /** @param list<MutationTest> $tests */
    public function prime(array $tests, int $processes): void
    {
        foreach (array_chunk($tests, max(1, $processes)) as $batch) {
            $running = [];
            try {
                foreach ($batch as $test) {
                    [$process, $token] = $this->process($test);
                    $process->start();
                    $running[] = [$test, $process, $token];
                }
                foreach ($running as [$test, $process, $token]) {
                    $this->primed[$test->getId()] = $this->finish($test, $process, $token);
                }
            } finally {
                foreach ($running as [$_test, $process]) {
                    if ($process->isRunning()) {
                        $process->stop();
                    }
                }
            }
        }
    }

    public function notify(Uncovered $event): void
    {
        $cached = $this->primed[$event->test->getId()] ?? null;
        if ($cached !== null) {
            $event->test->updateResult($cached);
            return;
        }
        [$process, $token] = $this->process($event->test);
        $process->start();
        $event->test->updateResult($this->finish($event->test, $process, $token));
    }

    public static function requireInstalledReplacement(): void
    {
        $source = getenv('PEST_MUTATION_TESTING');
        if ($source === false || getenv(self::WORKER_TOKEN) === false) {
            return;
        }
        $replacement = getenv('PEST_MUTATION_FILE');
        $installed = hash_file('xxh3', $source);
        if ($replacement === false || $installed === false || $installed !== hash_file('xxh3', $replacement)) {
            throw new \RuntimeException('Mutation fallback did not install the requested replacement.');
        }
    }

    public static function recordCompletedRun(int $tests, int $exitCode): void
    {
        $token = getenv(self::WORKER_TOKEN);
        if ($tests > 0 && $token !== false) {
            $receipt = self::receipt($token, $exitCode);
            if (fwrite(STDERR, $receipt) !== strlen($receipt)) {
                throw new \RuntimeException('Cannot record completed mutation tests.');
            }
        }
    }

    /** @return array{Process,string} */
    private function process(?MutationTest $test): array
    {
        $token = bin2hex(random_bytes(16));
        $process = new Process($this->command, $this->directory, [
            'PEST_MUTATION_TESTING' => $test === null ? false : $test->mutation->file->getRealPath(),
            'PEST_MUTATION_FILE' => $test === null ? false : $test->mutation->modifiedSourcePath,
            'XDEBUG_MODE' => 'off',
            self::WORKER_TOKEN => $token,
        ], timeout: $this->timeout);
        return [$process, $token];
    }

    private function finish(MutationTest $test, Process $process, string $token): MutationTestResult
    {
        try {
            $process->wait();
        } catch (ProcessTimedOutException $error) {
            $this->report($test->getId(), $process);
            throw new \RuntimeException(
                'Mutation fallback did not complete a test run before the timeout.',
                previous: $error,
            );
        }
        $this->report($test->getId(), $process);
        $this->requireCompletedRun($process, $token);
        return $process->isSuccessful() ? MutationTestResult::Untested : MutationTestResult::Tested;
    }

    private function requireCompletedRun(Process $process, string $token): void
    {
        $exitCode = $process->getExitCode();
        if (!in_array($exitCode, [0, 1, 2], true) || !str_contains($process->getErrorOutput(), self::receipt($token, $exitCode))) {
            throw new \RuntimeException('Mutation fallback did not complete a test run: ' . $process->getOutput() . $process->getErrorOutput());
        }
    }

    private static function receipt(string $token, int $exitCode): string
    {
        return "\nConfig mutation result: $token:$exitCode\n";
    }

    private function report(string $name, Process $process): void
    {
        if ($this->reportDirectory === null) {
            return;
        }
        if (!is_dir($this->reportDirectory) && !mkdir($this->reportDirectory, recursive: true) && !is_dir($this->reportDirectory)) {
            throw new \RuntimeException('Cannot create mutation worker report directory.');
        }
        $output = 'exit=' . $process->getExitCode() . PHP_EOL . $process->getOutput() . $process->getErrorOutput();
        if (file_put_contents($this->reportDirectory . '/' . $name . '.log', $output) === false) {
            throw new \RuntimeException('Cannot save mutation worker report.');
        }
    }
}
