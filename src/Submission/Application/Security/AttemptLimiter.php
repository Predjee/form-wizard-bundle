<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Security;

use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Fixed-window counter in the application cache, so it works on shared hosting without extra services.
 * Every read-modify-write holds a lock on the counter, so parallel requests cannot all pass on the same count.
 * Subjects (IP addresses, e-mail addresses, codes) are hashed before they become cache keys.
 *
 * @internal
 */
final readonly class AttemptLimiter
{
    private const float LOCK_TTL = 10.0;

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
        #[Autowire(service: 'lock.factory')]
        private LockFactory $locks,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * Counts one attempt; false when the subject already used up its attempts in the current window.
     * A maximum of 0 disables the limit.
     */
    public function attempt(string $bucket, string $subject, int $max, int $interval): bool
    {
        if ($max <= 0) {
            return true;
        }

        return $this->locked($bucket, $subject, function (string $key) use ($max, $interval): bool {
            if ($this->count($key) >= $max) {
                return false;
            }
            $this->increment($key, $interval);

            return true;
        });
    }

    public function isExhausted(string $bucket, string $subject, int $max): bool
    {
        return $max > 0 && $this->count($this->key($bucket, $subject)) >= $max;
    }

    public function hit(string $bucket, string $subject, int $interval): void
    {
        $this->locked($bucket, $subject, fn (string $key) => $this->increment($key, $interval));
    }

    /**
     * Gives back one attempt that was taken before the outcome was known.
     */
    public function refund(string $bucket, string $subject): void
    {
        $this->locked($bucket, $subject, function (string $key): void {
            $item = $this->cache->getItem($key);
            $value = $this->window($item->isHit() ? $item->get() : null);
            if ($value === null || $value['count'] <= 0) {
                return;
            }
            --$value['count'];
            $this->store($key, $value);
        });
    }

    /**
     * @template T
     * @param \Closure(string): T $update
     * @return T
     */
    private function locked(string $bucket, string $subject, \Closure $update): mixed
    {
        $key = $this->key($bucket, $subject);
        $lock = $this->locks->createLock($key, self::LOCK_TTL);
        $lock->acquire(true);

        try {
            return $update($key);
        } finally {
            $lock->release();
        }
    }

    private function increment(string $key, int $interval): void
    {
        $item = $this->cache->getItem($key);
        $value = $this->window($item->isHit() ? $item->get() : null) ?? [
            'count' => 0,
            'until' => $this->clock->now()->getTimestamp() + $interval,
        ];
        ++$value['count'];
        $this->store($key, $value);
    }

    /**
     * @param array{count: int, until: int} $value
     */
    private function store(string $key, array $value): void
    {
        $item = $this->cache->getItem($key);
        $item->set($value);
        $item->expiresAt(new \DateTimeImmutable('@' . $value['until']));
        $this->cache->save($item);
    }

    private function count(string $key): int
    {
        $item = $this->cache->getItem($key);

        return $this->window($item->isHit() ? $item->get() : null)['count'] ?? 0;
    }

    /**
     * The stored window while it is still running.
     *
     * @return array{count: int, until: int}|null
     */
    private function window(mixed $value): ?array
    {
        if (! \is_array($value)) {
            return null;
        }
        $until = (int) ($value['until'] ?? 0);
        if ($until < $this->clock->now()->getTimestamp()) {
            return null;
        }

        return [
            'count' => (int) ($value['count'] ?? 0),
            'until' => $until,
        ];
    }

    private function key(string $bucket, string $subject): string
    {
        return 'yiggle_hive_' . $bucket . '_' . hash('sha256', $subject);
    }
}
