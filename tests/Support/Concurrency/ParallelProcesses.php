<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Concurrency;

use PHPUnit\Framework\Assert;

/**
 * Each in its own process with its own connection, starting at one shared moment it receives as its last argument.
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
