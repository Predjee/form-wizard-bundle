<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Application\RateLimit;

/**
 * Turns a `yiggle_hive.spam_protection` limit into the configuration of a Symfony rate limiter factory.
 *
 * @internal
 */
final class RateLimitPolicy
{
    public const string STORAGE = 'yiggle_hive.rate_limit.storage';

    /**
     * @return array{id: string, policy: 'no_limit'}|array{id: string, policy: 'sliding_window', limit: int, interval: string}
     */
    public static function of(string $id, int $max, int $intervalSeconds): array
    {
        if ($max <= 0) {
            return [
                'id' => $id,
                'policy' => 'no_limit',
            ];
        }

        return [
            'id' => $id,
            'policy' => 'sliding_window',
            'limit' => $max,
            'interval' => $intervalSeconds . ' seconds',
        ];
    }

    /**
     * Subjects are IP and e-mail addresses; the limiter stores its key in the cache, so only a hash goes in.
     */
    public static function key(string $subject): string
    {
        return hash('sha256', $subject);
    }
}
