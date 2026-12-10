<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Security;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Yiggle\Hive\Submission\Application\Security\AttemptLimiter;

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

    public const string OPENED = '_fw_opened';

    public function __construct(
        private AttemptLimiter $limiter,
        #[Autowire(param: 'kernel.secret')]
        private string $secret,
        #[Autowire(param: 'yiggle_hive.spam_protection.honeypot')]
        private bool $honeypot = true,
        #[Autowire(param: 'yiggle_hive.spam_protection.min_seconds')]
        private int $minSeconds = 3,
        #[Autowire(param: 'yiggle_hive.spam_protection.max_completions')]
        private int $maxCompletions = 20,
        #[Autowire(param: 'yiggle_hive.spam_protection.interval')]
        private int $interval = 3600,
        #[Autowire(param: 'yiggle_hive.spam_protection.max_previews')]
        private int $maxPreviews = 600,
        private ClockInterface $clock = new NativeClock(),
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
        // The first view writes nothing so it can be shared-cached; the form carries its opening time.
        if ($request->isMethodSafe() || ! $request->hasSession()) {
            return;
        }
        $session = $request->getSession();
        $started = $session->get($this->key('started', $wizardId));
        $now = $this->now();
        $session->set($this->key('started', $wizardId), min(
            \is_int($started) ? $started : $now,
            $this->openedAt($request, $wizardId) ?? $now,
        ));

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
        if ($this->minSeconds > 0 && (! \is_int($started) || $this->now() - $started < $this->minSeconds)) {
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
        return $this->limiter->isExhausted('limit', (string) $request->getClientIp(), $this->maxCompletions);
    }

    /**
     * Counts one finished wizard; false when the client used up its finished wizards for the current window.
     */
    public function claimCompletion(Request $request): bool
    {
        return $this->limiter->attempt('limit', (string) $request->getClientIp(), $this->maxCompletions, $this->interval);
    }

    /**
     * Receipt previews and live validation per IP address; false when the limit is reached.
     */
    public function allowPreview(Request $request): bool
    {
        return $this->limiter->attempt('preview', (string) $request->getClientIp(), $this->maxPreviews, $this->interval);
    }

    public function usesTimeCheck(): bool
    {
        return $this->minSeconds > 0;
    }

    /**
     * Signed so a bot cannot claim to have opened the form long ago without fetching it.
     */
    public function openedStamp(string $wizardId): string
    {
        $time = (string) $this->now();

        return $time . '.' . $this->sign($wizardId, $time);
    }

    private function openedAt(Request $request, string $wizardId): ?int
    {
        $stamp = $request->request->all('wizard_flow')[self::OPENED] ?? null;
        if (! \is_string($stamp) || preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $stamp, $parts) !== 1) {
            return null;
        }

        $time = (int) $parts[1];

        return $time <= $this->now() && hash_equals($this->sign($wizardId, $parts[1]), $parts[2]) ? $time : null;
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private function sign(string $wizardId, string $time): string
    {
        return hash_hmac('sha256', 'fw_opened|' . $wizardId . '|' . $time, $this->secret);
    }

    private function key(string $name, string $wizardId): string
    {
        return 'yiggle_fw_' . $name . '_' . $wizardId;
    }
}
