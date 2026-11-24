<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Security;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Fixed-window counter in the application cache, so it works on shared hosting without extra packages.
 * Subjects (IP addresses, e-mail addresses, codes) are hashed before they become cache keys.
 *
 * @internal
 */
final readonly class AttemptLimiter
{
    public function __construct(
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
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
        if ($this->count($bucket, $subject) >= $max) {
            return false;
        }

        $this->hit($bucket, $subject, $interval);

        return true;
    }

    public function isExhausted(string $bucket, string $subject, int $max): bool
    {
        return $max > 0 && $this->count($bucket, $subject) >= $max;
    }

    public function hit(string $bucket, string $subject, int $interval): void
    {
        $item = $this->cache->getItem($this->key($bucket, $subject));
        $value = $item->isHit() && \is_array($item->get()) ? $item->get() : null;
        if ($value === null || (int) ($value['until'] ?? 0) < time()) {
            $value = [
                'count' => 0,
                'until' => time() + $interval,
            ];
        }
        $value['count'] = (int) ($value['count'] ?? 0) + 1;
        $item->set($value);
        $item->expiresAt(new \DateTimeImmutable('@' . (int) $value['until']));
        $this->cache->save($item);
    }

    private function count(string $bucket, string $subject): int
    {
        $item = $this->cache->getItem($this->key($bucket, $subject));
        $value = $item->isHit() ? $item->get() : null;
        if (! \is_array($value) || (int) ($value['until'] ?? 0) < time()) {
            return 0;
        }

        return (int) ($value['count'] ?? 0);
    }

    private function key(string $bucket, string $subject): string
    {
        return 'yiggle_fw_' . $bucket . '_' . hash('sha256', $subject);
    }
}
