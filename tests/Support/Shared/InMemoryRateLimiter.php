<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Shared;

use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use Yiggle\Hive\Shared\Application\RateLimit\RateLimitPolicy;

final class InMemoryRateLimiter
{
    public static function allowing(int $max, int $intervalSeconds = 3600, StorageInterface $storage = new InMemoryStorage()): RateLimiterFactory
    {
        return new RateLimiterFactory(RateLimitPolicy::of('test', $max, $intervalSeconds), $storage);
    }
}
