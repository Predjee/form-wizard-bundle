<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Security;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Yiggle\Hive\Shared\Application\RateLimit\RateLimitPolicy;

/**
 * Keeps bots out of public forms without a captcha or an extra package: a hidden honeypot field,
 * a minimum time between opening and finishing a form, and a per-IP limit on finished forms.
 *
 * @internal
 */
final readonly class SpamGuard
{
    public const string HONEYPOT = '_hive_hp';

    public const string OPENED = '_hive_opened';

    public const string COMPLETION_LIMITER = 'yiggle_hive.rate_limit.completions';

    public const string PREVIEW_LIMITER = 'yiggle_hive.rate_limit.previews';

    public function __construct(
        #[Autowire(service: self::COMPLETION_LIMITER)]
        private RateLimiterFactoryInterface $completions,
        #[Autowire(service: self::PREVIEW_LIMITER)]
        private RateLimiterFactoryInterface $previews,
        #[Autowire(param: 'kernel.secret')]
        private string $secret,
        #[Autowire(param: 'yiggle_hive.spam_protection.honeypot')]
        private bool $honeypot = true,
        #[Autowire(param: 'yiggle_hive.spam_protection.min_seconds')]
        private int $minSeconds = 3,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    public function usesHoneypot(): bool
    {
        return $this->honeypot;
    }

    /**
     * Call on every request of a form: remembers when it was opened and whether a bot filled the honeypot.
     */
    public function observe(Request $request, string $formId): void
    {
        // The first view writes nothing so it can be shared-cached; the form carries its opening time.
        if ($request->isMethodSafe() || ! $request->hasSession()) {
            return;
        }
        $session = $request->getSession();
        $started = $session->get($this->key('started', $formId));
        $now = $this->now();
        $session->set($this->key('started', $formId), min(
            \is_int($started) ? $started : $now,
            $this->openedAt($request, $formId) ?? $now,
        ));

        $posted = $request->request->all('hive_flow');
        if ($this->honeypot && \is_string($posted[self::HONEYPOT] ?? null) && trim($posted[self::HONEYPOT]) !== '') {
            $session->set($this->key('trapped', $formId), true);
        }
    }

    /**
     * Returns the reason when finishing now looks automated, null when it looks human.
     */
    public function suspicion(Request $request, string $formId): ?string
    {
        if (! $request->hasSession()) {
            return 'no session';
        }
        $session = $request->getSession();
        if ($session->get($this->key('trapped', $formId)) === true) {
            return 'honeypot filled';
        }
        $started = $session->get($this->key('started', $formId));
        if ($this->minSeconds > 0 && (! \is_int($started) || $this->now() - $started < $this->minSeconds)) {
            return 'finished too fast';
        }

        return null;
    }

    public function forget(Request $request, string $formId): void
    {
        if ($request->hasSession()) {
            $request->getSession()->remove($this->key('started', $formId));
            $request->getSession()->remove($this->key('trapped', $formId));
        }
    }

    /**
     * Whether this client has used up its finished forms for the current window. Does not count.
     */
    public function isLimited(Request $request): bool
    {
        return $this->completions->create(self::client($request))->consume(0)->getRemainingTokens() <= 0;
    }

    /**
     * Counts one finished form; false when the client used up its finished forms for the current window.
     */
    public function claimCompletion(Request $request): bool
    {
        return $this->completions->create(self::client($request))->consume()->isAccepted();
    }

    /**
     * Receipt previews and live validation per IP address; false when the limit is reached.
     */
    public function allowPreview(Request $request): bool
    {
        return $this->previews->create(self::client($request))->consume()->isAccepted();
    }

    public function usesTimeCheck(): bool
    {
        return $this->minSeconds > 0;
    }

    /**
     * Signed so a bot cannot claim to have opened the form long ago without fetching it.
     */
    public function openedStamp(string $formId): string
    {
        $time = (string) $this->now();

        return $time . '.' . $this->sign($formId, $time);
    }

    private function openedAt(Request $request, string $formId): ?int
    {
        $stamp = $request->request->all('hive_flow')[self::OPENED] ?? null;
        if (! \is_string($stamp) || preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $stamp, $parts) !== 1) {
            return null;
        }

        $time = (int) $parts[1];

        return $time <= $this->now() && hash_equals($this->sign($formId, $parts[1]), $parts[2]) ? $time : null;
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    private function sign(string $formId, string $time): string
    {
        return hash_hmac('sha256', 'hive_opened|' . $formId . '|' . $time, $this->secret);
    }

    private function key(string $name, string $formId): string
    {
        return 'yiggle_hive_' . $name . '_' . $formId;
    }

    private static function client(Request $request): string
    {
        return RateLimitPolicy::key((string) $request->getClientIp());
    }
}
