<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Concurrency;

use PHPUnit\Framework\Assert;

/**
 * Runs one PHP script per visitor in its own process, so each has its own database connection, and lets them all
 * start their work at the same moment: the script gets that moment as its last argument and waits for it.
 */
final class ParallelProcesses
{
    // Long enough for every process to boot its kernel before the shared moment.
    private const float START_DELAY = 3.0;

    /**
     * @param list<list<string>> $arguments one argument list per process
     * @param list<string> $outcomes what a process may print
     * @return list<string> the printed outcomes, sorted
     */
    public static function run(string $script, array $arguments, array $outcomes): array
    {
        $startAt = (string) (microtime(true) + self::START_DELAY);
        $processes = array_map(static fn (array $args): array => self::start([\PHP_BINARY, $script, ...$args, $startAt]), $arguments);

        $results = array_map(static fn (array $process): string => self::finish($process, $outcomes), $processes);
        sort($results);

        return $results;
    }

    /**
     * @param list<string> $command
     * @return array{0: resource, 1: resource, 2: resource}
     */
    private static function start(array $command): array
    {
        $process = proc_open($command, [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);
        Assert::assertIsResource($process);

        return [$process, $pipes[1], $pipes[2]];
    }

    /**
     * @param array{0: resource, 1: resource, 2: resource} $process
     * @param list<string> $outcomes
     */
    private static function finish(array $process, array $outcomes): string
    {
        [$handle, $output, $errors] = $process;
        $result = trim((string) stream_get_contents($output));
        $error = (string) stream_get_contents($errors);
        proc_close($handle);
        Assert::assertContains($result, $outcomes, $error);

        return $result;
    }
}
