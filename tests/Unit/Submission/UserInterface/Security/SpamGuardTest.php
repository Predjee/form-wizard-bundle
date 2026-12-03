<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Submission\UserInterface\Security;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Yiggle\FormWizardBundle\Submission\Application\Security\AttemptLimiter;
use Yiggle\FormWizardBundle\Submission\UserInterface\Security\SpamGuard;

final class SpamGuardTest extends TestCase
{
    private const string WIZARD = 'wizard-1';

    private Session $session;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
    }

    public function testFilledHoneypotIsSuspicious(): void
    {
        $guard = $this->guard(minSeconds: 0);
        $guard->observe($this->request([
            SpamGuard::HONEYPOT => 'https://spam.example',
        ]), self::WIZARD);

        self::assertSame('honeypot filled', $guard->suspicion($this->request(), self::WIZARD));
    }

    public function testWhitespaceInHoneypotIsIgnored(): void
    {
        $guard = $this->guard(minSeconds: 0);
        $guard->observe($this->request([
            SpamGuard::HONEYPOT => '   ',
        ]), self::WIZARD);

        self::assertNull($guard->suspicion($this->request(), self::WIZARD));
    }

    public function testHoneypotIsIgnoredWhenSwitchedOff(): void
    {
        $guard = $this->guard(honeypot: false, minSeconds: 0);
        $guard->observe($this->request([
            SpamGuard::HONEYPOT => 'filled',
        ]), self::WIZARD);

        self::assertFalse($guard->usesHoneypot());
        self::assertNull($guard->suspicion($this->request(), self::WIZARD));
    }

    public function testFinishingTooFastIsSuspicious(): void
    {
        $guard = $this->guard(minSeconds: 3);
        $guard->observe($this->request(), self::WIZARD);

        self::assertSame('finished too fast', $guard->suspicion($this->request(), self::WIZARD));
    }

    public function testFinishingWithoutOpeningTheWizardIsSuspicious(): void
    {
        self::assertSame('finished too fast', $this->guard(minSeconds: 3)->suspicion($this->request(), self::WIZARD));
    }

    public function testFinishingAfterTheMinimumTimeLooksHuman(): void
    {
        $guard = $this->guard(minSeconds: 3);
        $guard->observe($this->request(), self::WIZARD);
        $this->session->set('yiggle_fw_started_' . self::WIZARD, time() - 10);

        self::assertNull($guard->suspicion($this->request(), self::WIZARD));
    }

    public function testObserveKeepsTheFirstOpeningTime(): void
    {
        $guard = $this->guard(minSeconds: 3);
        $this->session->set('yiggle_fw_started_' . self::WIZARD, time() - 10);
        $guard->observe($this->request(), self::WIZARD);

        self::assertNull($guard->suspicion($this->request(), self::WIZARD));
    }

    public function testAViewWritesNothingToTheSession(): void
    {
        $request = Request::create('/wizard');
        $request->setSession($this->session);

        $this->guard(minSeconds: 3)->observe($request, self::WIZARD);

        self::assertFalse($this->session->isStarted());
    }

    public function testTheOpeningTimeInTheFormCounts(): void
    {
        $guard = $this->guard(minSeconds: 3);
        $opened = $this->stamp(time() - 10);
        $guard->observe($this->request([
            SpamGuard::OPENED => $opened,
        ]), self::WIZARD);

        self::assertNull($guard->suspicion($this->request(), self::WIZARD));
    }

    public function testAForgedOpeningTimeIsIgnored(): void
    {
        $guard = $this->guard(minSeconds: 3);
        $forged = (time() - 10) . '.' . str_repeat('a', 64);
        $guard->observe($this->request([
            SpamGuard::OPENED => $forged,
        ]), self::WIZARD);

        self::assertSame('finished too fast', $guard->suspicion($this->request(), self::WIZARD));
    }

    public function testAStampForAnotherFormIsIgnored(): void
    {
        $guard = $this->guard(minSeconds: 3);
        $other = $this->guard(minSeconds: 3)->openedStamp('other-wizard');
        $guard->observe($this->request([
            SpamGuard::OPENED => $other,
        ]), self::WIZARD);

        self::assertSame('finished too fast', $guard->suspicion($this->request(), self::WIZARD));
    }

    public function testMinimumOfZeroSecondsDisablesTheTimeCheck(): void
    {
        self::assertNull($this->guard(minSeconds: 0)->suspicion($this->request(), self::WIZARD));
    }

    public function testRequestWithoutSessionIsSuspicious(): void
    {
        $guard = $this->guard(minSeconds: 0);
        $request = Request::create('/wizard', 'POST');
        $guard->observe($request, self::WIZARD);

        self::assertSame('no session', $guard->suspicion($request, self::WIZARD));
    }

    public function testForgetClearsTheState(): void
    {
        $guard = $this->guard(minSeconds: 3);
        $guard->observe($this->request([
            SpamGuard::HONEYPOT => 'filled',
        ]), self::WIZARD);

        $guard->forget($this->request(), self::WIZARD);

        self::assertFalse($this->session->has('yiggle_fw_started_' . self::WIZARD));
        self::assertFalse($this->session->has('yiggle_fw_trapped_' . self::WIZARD));
    }

    public function testStateIsKeptPerWizard(): void
    {
        $guard = $this->guard(minSeconds: 0);
        $guard->observe($this->request([
            SpamGuard::HONEYPOT => 'filled',
        ]), self::WIZARD);

        self::assertNull($guard->suspicion($this->request(), 'wizard-2'));
    }

    public function testCompletionsAreLimitedPerIp(): void
    {
        $guard = $this->guard(maxCompletions: 2);

        self::assertFalse($guard->isLimited($this->request()));
        self::assertTrue($guard->claimCompletion($this->request()));
        self::assertFalse($guard->isLimited($this->request()));
        self::assertTrue($guard->claimCompletion($this->request()));

        self::assertTrue($guard->isLimited($this->request()));
        self::assertFalse($guard->claimCompletion($this->request()));
        self::assertFalse($guard->isLimited($this->request(ip: '10.0.0.2')));
    }

    public function testZeroMaxCompletionsNeverLimits(): void
    {
        $guard = $this->guard(maxCompletions: 0);
        for ($i = 0; $i < 5; ++$i) {
            self::assertTrue($guard->claimCompletion($this->request()));
        }

        self::assertFalse($guard->isLimited($this->request()));
    }

    public function testPreviewsAreLimitedPerIp(): void
    {
        $guard = $this->guard(maxPreviews: 2);

        self::assertTrue($guard->allowPreview($this->request()));
        self::assertTrue($guard->allowPreview($this->request()));
        self::assertFalse($guard->allowPreview($this->request()));
        self::assertTrue($guard->allowPreview($this->request(ip: '10.0.0.2')));
    }

    private function guard(
        bool $honeypot = true,
        int $minSeconds = 3,
        int $maxCompletions = 20,
        int $maxPreviews = 600,
    ): SpamGuard {
        return new SpamGuard(
            new AttemptLimiter(new ArrayAdapter(), new LockFactory(new InMemoryStore())),
            secret: 'test-secret',
            honeypot: $honeypot,
            minSeconds: $minSeconds,
            maxCompletions: $maxCompletions,
            interval: 3600,
            maxPreviews: $maxPreviews,
        );
    }

    private function stamp(int $time): string
    {
        $time = (string) $time;

        return $time . '.' . hash_hmac('sha256', 'fw_opened|' . self::WIZARD . '|' . $time, 'test-secret');
    }

    /**
     * @param array<string, string> $posted
     */
    private function request(array $posted = [], string $ip = '10.0.0.1'): Request
    {
        $request = Request::create('/wizard', 'POST', [
            'wizard_flow' => $posted,
        ], server: [
            'REMOTE_ADDR' => $ip,
        ]);
        $request->setSession($this->session);

        return $request;
    }
}
