<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Session;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionStateInterface;
use Yiggle\Hive\Submission\Application\Completion\CompletionStatus;
use Yiggle\Hive\Submission\Application\Completion\CompletionSummary;

/**
 * @internal Keeps the completion state in the visitor's session.
 *           This implementation detail may change.
 */
final readonly class SessionCompletionState implements CompletionStateInterface
{
    private const string SESSION_PREFIX = 'hive_completed_';

    private const string DATA_SUFFIX = '_data';

    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function markCompleted(string $formId, ?CompletionSummary $summary = null): void
    {
        $session = $this->requestStack->getSession();
        $session->set($this->key($formId), true);

        if ($summary !== null) {
            $this->storeSummary($formId, $summary);
        }
    }

    public function storeSummary(string $formId, CompletionSummary $summary): void
    {
        $this->requestStack->getSession()->set($this->key($formId) . self::DATA_SUFFIX, $summary);
    }

    public function markHeldResult(string $formId, string $submissionUuid, CompletionStatus $status): void
    {
        $session = $this->requestStack->getSession();
        $session->set($this->key($formId) . '_submission', $submissionUuid);
        $session->set($this->key($formId) . '_status', $status->value);
    }

    public function getSubmissionUuid(string $formId): ?string
    {
        $uuid = $this->existingSession()?->get($this->key($formId) . '_submission');

        return \is_string($uuid) ? $uuid : null;
    }

    public function getRetryToken(string $formId): string
    {
        $session = $this->requestStack->getSession();
        $key = $this->key($formId) . '_retry_token';
        $token = $session->get($key);
        if (! \is_string($token)) {
            $token = bin2hex(random_bytes(32));
            $session->set($key, $token);
        }

        return $token;
    }

    public function consumeHeldStatus(string $formId): ?CompletionStatus
    {
        $status = $this->existingSession()?->remove($this->key($formId) . '_status');

        return \is_string($status) ? CompletionStatus::tryFrom($status) : null;
    }

    public function getSummary(string $formId): ?CompletionSummary
    {
        $data = $this->existingSession()?->get($this->key($formId) . self::DATA_SUFFIX);

        return $data instanceof CompletionSummary ? $data : null;
    }

    public function consume(string $formId): bool
    {
        $session = $this->existingSession();
        $key = $this->key($formId);

        if ($session === null || $session->get($key) !== true) {
            return false;
        }

        $session->remove($key);

        return true;
    }

    public function clear(string $formId): void
    {
        $session = $this->existingSession();
        if ($session === null) {
            return;
        }
        $session->remove($this->key($formId) . '_submission');
        $session->remove($this->key($formId) . '_retry_token');
        $session->remove($this->key($formId) . '_status');
        $session->remove($this->key($formId));
        $session->remove($this->key($formId) . self::DATA_SUFFIX);
    }

    /**
     * Reading a session the visitor does not have yet would start one and make their first view uncacheable.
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

    private function key(string $formId): string
    {
        return self::SESSION_PREFIX . $formId;
    }
}
