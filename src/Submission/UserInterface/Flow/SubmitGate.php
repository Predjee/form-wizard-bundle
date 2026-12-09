<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\UserInterface\Flow;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Application\Completion\WizardCompletionService;
use Yiggle\Hive\Submission\UserInterface\Security\SpamGuard;

/**
 * Keeps abuse out of a public wizard: the rate limit on every post, and before a finished wizard is completed the
 * captcha, the spam checks and the limit on completions. Every refusal is logged with the visitor's network only.
 *
 * @internal
 */
final readonly class SubmitGate
{
    public function __construct(
        private WizardCompletionService $completion,
        private ?SpamGuard $spamGuard = null,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Records the request and tells whether a post may be handled at all.
     */
    public function admits(Request $request, string $wizardId): bool
    {
        $this->spamGuard?->observe($request, $wizardId);
        if ($request->isMethod('POST') && $this->spamGuard?->isLimited($request) === true) {
            $this->logRateLimited($request, $wizardId);

            return false;
        }

        return true;
    }

    public function verdict(Request $request, WizardFormInterface $wizard): SubmitVerdict
    {
        $wizardId = $wizard->getUuid();
        if (! $this->passesCaptcha($request, $wizard)) {
            $this->logger->warning('Form wizard: captcha failed, submission not processed.', [
                'wizard' => $wizardId,
                'network' => self::network($request),
            ]);

            return SubmitVerdict::CaptchaFailed;
        }

        $suspicion = $this->spamGuard?->suspicion($request, $wizardId);
        $this->spamGuard?->forget($request, $wizardId);
        if ($suspicion !== null) {
            $this->logger->warning('Form wizard: submission blocked as spam.', [
                'wizard' => $wizardId,
                'reason' => $suspicion,
                'network' => self::network($request),
            ]);

            return SubmitVerdict::Spam;
        }

        if ($this->spamGuard?->claimCompletion($request) === false) {
            $this->logRateLimited($request, $wizardId);

            return SubmitVerdict::RateLimited;
        }

        return SubmitVerdict::Accepted;
    }

    private function passesCaptcha(Request $request, WizardFormInterface $wizard): bool
    {
        $field = $this->completion->captchaResponseField($wizard);
        $token = $field !== null ? $request->request->get($field) : null;

        return $this->completion->passesCaptcha($wizard, \is_string($token) ? $token : null, $request->getClientIp());
    }

    private function logRateLimited(Request $request, string $wizardId): void
    {
        $this->logger->warning('Form wizard: rate limit reached, request not processed.', [
            'wizard' => $wizardId,
            'network' => self::network($request),
        ]);
    }

    /**
     * The visitor's network without the host part: enough to spot abuse from one place, not personal data in logs.
     */
    private static function network(Request $request): ?string
    {
        $ip = $request->getClientIp();

        return $ip === null ? null : IpUtils::anonymize($ip);
    }
}
