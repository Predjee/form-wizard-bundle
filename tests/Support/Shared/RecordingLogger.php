<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Shared;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Keeps the errors the app logs, so a test asserts what was logged instead of how a logger prints it. The records
 * are static because the test client boots a new kernel, and with it a new logger, for each request.
 */
final class RecordingLogger extends AbstractLogger
{
    private const array ERROR_LEVELS = [LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY];

    /**
     * @var list<string>
     */
    private static array $errors = [];

    /**
     * @param array<array-key, mixed> $context
     */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        if (! \in_array($level, self::ERROR_LEVELS, true)) {
            return;
        }

        self::$errors[] = self::interpolate((string) $message, $context);
    }

    /**
     * @return list<string>
     */
    public static function errors(): array
    {
        return self::$errors;
    }

    public static function forget(): void
    {
        self::$errors = [];
    }

    /**
     * @param array<array-key, mixed> $context
     */
    private static function interpolate(string $message, array $context): string
    {
        $replacements = [];
        foreach ($context as $key => $value) {
            $replacements['{' . $key . '}'] = match (true) {
                $value === null, \is_scalar($value), $value instanceof \Stringable => (string) $value,
                $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::RFC3339),
                \is_object($value) => '[object ' . $value::class . ']',
                default => '[' . \gettype($value) . ']',
            };
        }

        return strtr($message, $replacements);
    }
}
