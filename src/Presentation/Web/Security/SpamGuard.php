<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Presentation\Web\Security;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * Keeps bots out of public wizards without a captcha or an extra package: a hidden honeypot field,
 * a minimum time between opening and finishing a wizard, and a per-IP limit on finished wizards
 * (fixed window in the application cache).
 *
 * @internal
 */
final readonly class SpamGuard
{
    public const string HONEYPOT = '_fw_hp';

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private CacheItemPoolInterface $cache,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.honeypot')]
        private bool $honeypot = true,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.min_seconds')]
        private int $minSeconds = 3,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.max_completions')]
        private int $maxCompletions = 20,
        #[Autowire(param: 'yiggle_form_wizard.spam_protection.interval')]
        private int $interval = 3600,
    ) {
    }

    public function usesHoneypot(): bool
    {
        return $this->honeypot;
    }

    /**
     * Call on every request of a wizard: remembers when it was opened and whether a bot filled the honeypot.
     */
    public function observe(Request $request, string $wizardId): void
    {
        if (! $request->hasSession()) {
            return;
        }
        $session = $request->getSession();
        if (! $session->has($this->key('started', $wizardId))) {
            $session->set($this->key('started', $wizardId), time());
        }

        $posted = $request->request->all('wizard_flow');
        if ($this->honeypot && \is_string($posted[self::HONEYPOT] ?? null) && trim($posted[self::HONEYPOT]) !== '') {
            $session->set($this->key('trapped', $wizardId), true);
        }
    }

    /**
     * Returns the reason when finishing now looks automated, null when it looks human.
     */
    public function suspicion(Request $request, string $wizardId): ?string
    {
        if (! $request->hasSession()) {
            return 'no session';
        }
        $session = $request->getSession();
        if ($session->get($this->key('trapped', $wizardId)) === true) {
            return 'honeypot filled';
        }
        $started = $session->get($this->key('started', $wizardId));
        if ($this->minSeconds > 0 && (! \is_int($started) || time() - $started < $this->minSeconds)) {
            return 'finished too fast';
        }

        return null;
    }

    public function forget(Request $request, string $wizardId): void
    {
        if ($request->hasSession()) {
            $request->getSession()->remove($this->key('started', $wizardId));
            $request->getSession()->remove($this->key('trapped', $wizardId));
        }
    }

    /**
     * Whether this client has used up its finished wizards for the current window. Does not count.
     */
    public function isLimited(Request $request): bool
    {
        return $this->maxCompletions > 0 && $this->count($request) >= $this->maxCompletions;
    }

    public function countCompletion(Request $request): void
    {
        if ($this->maxCompletions <= 0) {
            return;
        }
        $item = $this->cache->getItem($this->limitKey($request));
        $value = $item->isHit() && \is_array($item->get()) ? $item->get() : ['count' => 0, 'until' => time() + $this->interval];
        $value['count'] = (int) ($value['count'] ?? 0) + 1;
        $item->set($value);
        $item->expiresAt(new \DateTimeImmutable('@' . (int) ($value['until'] ?? time() + $this->interval)));
        $this->cache->save($item);
    }

    private function count(Request $request): int
    {
        $item = $this->cache->getItem($this->limitKey($request));
        $value = $item->isHit() ? $item->get() : null;
        if (! \is_array($value) || (int) ($value['until'] ?? 0) < time()) {
            return 0;
        }

        return (int) ($value['count'] ?? 0);
    }

    private function limitKey(Request $request): string
    {
        return 'yiggle_fw_limit_' . hash('sha256', (string) $request->getClientIp());
    }

    private function key(string $name, string $wizardId): string
    {
        return 'yiggle_fw_' . $name . '_' . $wizardId;
    }
}
