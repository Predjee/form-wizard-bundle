<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Submission\Application\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class AttemptLimiterConcurrencyTest extends TestCase
{
    private const int WORKERS = 12;

    private const int MAX = 5;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/fw-limiter-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/locks', 0o777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testParallelAttemptsNeverPassMoreThanTheLimit(): void
    {
        $startAt = (string) (microtime(true) + 1.0);
        $workers = [];
        for ($i = 0; $i < self::WORKERS; ++$i) {
            $process = proc_open(
                [\PHP_BINARY, \dirname(__DIR__, 4) . '/Fixtures/Concurrency/attempt-limiter-worker.php', $this->directory, $startAt, (string) self::MAX],
                [
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes,
            );
            self::assertIsResource($process);
            $workers[] = [$process, $pipes];
        }

        $outcomes = [];
        foreach ($workers as [$process, $pipes]) {
            $output = (string) stream_get_contents($pipes[1]);
            $errors = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), $errors);
            $outcomes[] = $output;
        }

        $counts = array_count_values($outcomes);
        self::assertSame(self::MAX, $counts['passed'] ?? 0);
        self::assertSame(self::WORKERS - self::MAX, $counts['refused'] ?? 0);
    }
}
