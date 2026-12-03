<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Session;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Submission\Application\Completion\CompletionStatus;
use Yiggle\FormWizardBundle\Submission\Application\Completion\WizardCompletionStateInterface;

/**
 * @internal Keeps the completion state in the visitor's session.
 *           This implementation detail may change.
 */
final readonly class SessionWizardCompletionState implements WizardCompletionStateInterface
{
    private const string SESSION_PREFIX = 'fw_completed_';

    private const string DATA_SUFFIX = '_data';

    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function markCompleted(string $wizardId, ?WizardReceiptInterface $receipt = null): void
    {
        $session = $this->requestStack->getSession();
        $session->set($this->key($wizardId), true);

        if ($receipt !== null) {
            $this->storeSummary($wizardId, $receipt);
        }
    }

    public function storeSummary(string $wizardId, WizardReceiptInterface $receipt): void
    {
        $this->requestStack->getSession()->set($this->key($wizardId) . self::DATA_SUFFIX, $receipt);
    }

    public function markHeldResult(string $wizardId, string $submissionUuid, CompletionStatus $status): void
    {
        $session = $this->requestStack->getSession();
        $session->set($this->key($wizardId) . '_submission', $submissionUuid);
        $session->set($this->key($wizardId) . '_status', $status->value);
    }

    public function getSubmissionUuid(string $wizardId): ?string
    {
        $uuid = $this->existingSession()?->get($this->key($wizardId) . '_submission');

        return \is_string($uuid) ? $uuid : null;
    }

    public function getRetryToken(string $wizardId): string
    {
        $session = $this->requestStack->getSession();
        $key = $this->key($wizardId) . '_retry_token';
        $token = $session->get($key);
        if (! \is_string($token)) {
            $token = bin2hex(random_bytes(32));
            $session->set($key, $token);
        }

        return $token;
    }

    public function consumeHeldStatus(string $wizardId): ?CompletionStatus
    {
        $status = $this->existingSession()?->remove($this->key($wizardId) . '_status');

        return \is_string($status) ? CompletionStatus::tryFrom($status) : null;
    }

    public function getSummary(string $wizardId): ?WizardReceiptInterface
    {
        $data = $this->existingSession()?->get($this->key($wizardId) . self::DATA_SUFFIX);

        return $data instanceof WizardReceiptInterface ? $data : null;
    }

    public function consume(string $wizardId): bool
    {
        $session = $this->existingSession();
        $key = $this->key($wizardId);

        if ($session === null || $session->get($key) !== true) {
            return false;
        }

        $session->remove($key);

        return true;
    }

    public function clear(string $wizardId): void
    {
        $session = $this->existingSession();
        if ($session === null) {
            return;
        }
        $session->remove($this->key($wizardId) . '_submission');
        $session->remove($this->key($wizardId) . '_retry_token');
        $session->remove($this->key($wizardId) . '_status');
        $session->remove($this->key($wizardId));
        $session->remove($this->key($wizardId) . self::DATA_SUFFIX);
    }

    /**
     * Reading a session the visitor does not have yet would start one and make their first view uncacheable (ADR 018).
     */
    private function existingSession(): ?SessionInterface
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || ! $request->hasSession()) {
            return null;
        }

        $session = $request->getSession();

        return $request->hasPreviousSession() || $session->isStarted() ? $session : null;
    }

    private function key(string $wizardId): string
    {
        return self::SESSION_PREFIX . $wizardId;
    }
}
