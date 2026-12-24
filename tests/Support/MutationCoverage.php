<?php

declare(strict_types=1);

namespace Componenta\Config\Tests\Support;

use Pest\Mutate\Event\Events\TestSuite\StartMutationGeneration;
use Pest\Mutate\Event\Events\TestSuite\StartMutationGenerationSubscriber;
use Pest\Mutate\Mutation;
use Pest\Support\Coverage;
use RuntimeException;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\Serialization\Serializer;
use SebastianBergmann\CodeCoverage\Serialization\Unserializer;

final class MutationCoverage implements StartMutationGenerationSubscriber
{
    /** @var array<string,array<int,true>> */
    private array $coveredLines = [];
    public function __construct(private readonly MutationFallback $fallback) {}

    public function notify(StartMutationGeneration $event): void
    {
        $this->fallback->verifyControl();
        $path = Coverage::getPath();
        if ($path === '') {
            throw new RuntimeException('Pest did not provide a mutation coverage path.');
        }
        $report = (new Unserializer())->unserialize($path);
        $data = $report['codeCoverage'];
        $base = $report['basePath'] === '' ? '' : $report['basePath'] . DIRECTORY_SEPARATOR;
        $this->coveredLines = [];
        foreach ($data->lineCoverage() as $file => $lines) {
            foreach ($lines as $line => $hits) {
                if ($hits !== null && $hits !== []) {
                    $this->coveredLines[$base . $file][$line] = true;
                }
            }
        }

        // Pest reads this temporary report to build filters for its workers.
        self::selectTestClasses($data);
        (new Serializer())->write($path, $report);

        // Coverage is complete; subsequent PHP processes only need to execute assertions.
        putenv('XDEBUG_MODE=off');
        $_SERVER['XDEBUG_MODE'] = 'off';
        $_ENV['XDEBUG_MODE'] = 'off';
    }

    public static function selectTestClasses(ProcessedCodeCoverageData $data): void
    {
        $selectors = [];
        $indexes = [];
        foreach ($data->testIds() as $index => $id) {
            $name = str_contains($id, '::') ? explode('::', $id, 2)[0] . '::' : $id;
            $indexes[$index] = $selectors[$name] ??= count($selectors);
        }
        $lines = $data->lineCoverage();
        foreach ($lines as &$byLine) {
            foreach ($byLine as &$hits) {
                if ($hits === null || $hits === []) {
                    continue;
                }
                $selected = [];
                foreach ($hits as $index => $_) {
                    $selected[$indexes[$index]] = 1;
                }
                $hits = $selected;
            }
            unset($hits);
        }
        unset($byLine);
        $data->setTestIds(array_flip($selectors));
        $data->setLineCoverage($lines);
    }

    public function covers(Mutation $mutation): bool
    {
        foreach (range($mutation->startLine, $mutation->endLine) as $line) {
            if (isset($this->coveredLines[$mutation->file->getRealPath()][$line])) {
                return true;
            }
        }
        return false;
    }
}
