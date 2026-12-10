<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\Hive\Shared\Application\Check\Misconfiguration;
use Yiggle\Hive\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Application\Flow\SubmittedDataRejected;
use Yiggle\Hive\Submission\Application\Flow\WizardFlowData;
use Yiggle\Hive\Submission\Application\Message\CompleteWizard;
use Yiggle\Hive\Submission\Application\Receipt\NoStoredReceipts;
use Yiggle\Hive\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\Hive\Submission\Application\Security\CaptchaVerifierInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\WizardSubmissionRepositoryInterface;

/**
 * Decides availability, captcha, completion and held results of a website wizard. The flow driver in
 * UserInterface translates the neutral outcomes into responses.
 *
 * @internal
 */
final readonly class WizardCompletionService
{
    public function __construct(
        private MessageBusInterface $bus,
        private WizardCompletionStateInterface $completionState,
        private CompletionGateInterface $completionGate,
        private WizardSubmissionRepositoryInterface $submissions,
        private ?CaptchaVerifierInterface $captcha = null,
        private ?CapacityService $capacity = null,
        private StoredReceiptsInterface $receipts = new NoStoredReceipts(),
    ) {
    }

    /**
     * @return string|null the reason the wizard takes no submissions, or null when it does
     */
    public function unavailability(WizardFormInterface $wizard): ?string
    {
        return $this->capacity?->unavailability($wizard);
    }

    /**
     * @return string|null the request field holding the captcha answer, or null when no captcha applies
     */
    public function captchaResponseField(WizardFormInterface $wizard): ?string
    {
        return $this->captcha !== null && $wizard->isCaptchaEnabled() ? $this->captcha->responseField() : null;
    }

    public function passesCaptcha(WizardFormInterface $wizard, ?string $token, ?string $clientIp): bool
    {
        if ($this->captchaResponseField($wizard) === null) {
            return true;
        }

        return $token !== null && $this->captcha?->verify($token, $clientIp) === true;
    }

    /**
     * Spam looks like the normal success to the sender, but nothing is stored or mailed.
     */
    public function discard(WizardFormInterface $wizard): void
    {
        $this->completionState->markCompleted($wizard->getUuid());
    }

    public function complete(
        WizardFormInterface $wizard,
        WizardFlowData $data,
        string $currency,
        ?string $returnUrl,
        WizardReceiptInterface $summary,
    ): CompletionOutcome {
        $id = $wizard->getUuid();

        try {
            $result = $this->dispatch(new CompleteWizard(
                wizard: $wizard,
                data: $data,
                currency: $currency,
                returnUrl: $returnUrl,
            ));
        } catch (CapacityExceeded $exception) {
            return $exception->reason === CapacityService::OPTION_FULL
                ? CompletionOutcome::optionFull($exception->stepUuid)
                : CompletionOutcome::unavailable($exception->reason);
        } catch (SubmittedDataRejected $exception) {
            return CompletionOutcome::rejected($exception->translationKey);
        } catch (CompletionStartFailed $exception) {
            $this->completionState->markHeldResult($id, $exception->submissionUuid, CompletionStatus::Failed);

            return CompletionOutcome::held();
        }

        if ($wizard->getShowSummary()) {
            $this->completionState->storeSummary($id, $this->placedReceipt($result->submissionId) ?? $summary);
        }

        if ($result->requiresRedirect()) {
            return CompletionOutcome::redirect((string) $result->redirectUrl);
        }

        $this->completionState->markCompleted($id);

        return CompletionOutcome::completed();
    }

    /**
     * @param bool        $refresh    asks the gate for the current status instead of the one stored with the result
     * @param string|null $retryToken the token of a requested retry, null when no retry was requested
     *
     * @return HeldResult|null null when no submission is held for this wizard
     */
    public function heldResult(WizardFormInterface $wizard, bool $refresh, ?string $retryToken): ?HeldResult
    {
        $id = $wizard->getUuid();
        $uuid = $this->completionState->getSubmissionUuid($id);
        if ($uuid === null) {
            return null;
        }

        $submission = $this->submissions->findByUuid($uuid);
        if ($submission === null || $submission->getForm()->getUuid() !== $id) {
            return HeldResult::notFound();
        }

        $status = $this->heldStatus($id, $submission, $refresh);
        $expectedToken = $this->completionState->getRetryToken($id);
        if ($retryToken !== null) {
            if (! hash_equals($expectedToken, $retryToken)) {
                return HeldResult::forbidden();
            }
            if ($status->isRetryable()) {
                $retried = $this->retry($wizard, $submission);
                if ($retried instanceof HeldResult) {
                    return $retried;
                }
                $status = $retried;
            }
        }

        return HeldResult::show(
            $status,
            $this->completionState->getSummary($id),
            $status->isRetryable() ? $expectedToken : null,
        );
    }

    /**
     * The status stored with the result, or the gate's current one. A gate that cannot answer now leaves it pending.
     */
    private function heldStatus(string $wizardId, WizardSubmissionInterface $submission, bool $refresh): CompletionStatus
    {
        try {
            $status = $this->completionState->consumeHeldStatus($wizardId);

            return $status === null || $refresh ? $this->completionGate->status($submission) : $status;
        } catch (\Throwable) {
            return CompletionStatus::Pending;
        }
    }

    /**
     * Starts what the gate waits for again.
     *
     * @return HeldResult|CompletionStatus a result that replaces the page, or the status to show on it
     */
    private function retry(WizardFormInterface $wizard, WizardSubmissionInterface $submission): HeldResult|CompletionStatus
    {
        try {
            $redirectUrl = $this->completionGate->start($wizard, $submission);
            $this->completionState->markHeldResult($wizard->getUuid(), $submission->getUuid(), CompletionStatus::Pending);

            return $redirectUrl !== null && $redirectUrl !== '' ? HeldResult::redirect($redirectUrl) : CompletionStatus::Pending;
        } catch (CompletionStartFailed $exception) {
            // The gate has recorded the failed attempt.
            return $exception->getPrevious() instanceof CapacityExceeded ? HeldResult::soldOut() : CompletionStatus::Failed;
        }
    }

    /**
     * Dispatches the completion message and returns the result of its synchronous handler. Exceptions
     * from the handler are unwrapped so they can be decided on (e.g. {@see CapacityExceeded}).
     */
    private function dispatch(CompleteWizard $message): CompleteWizardResult
    {
        try {
            $envelope = $this->bus->dispatch($message);
        } catch (HandlerFailedException $exception) {
            throw $exception->getPrevious() ?? $exception;
        }

        $result = $envelope->last(HandledStamp::class)?->getResult();
        if (! $result instanceof CompleteWizardResult) {
            throw Misconfiguration::synchronousMessage(CompleteWizard::class);
        }

        return $result;
    }

    private function placedReceipt(string $submissionUuid): ?WizardReceiptInterface
    {
        $submission = $this->submissions->findByUuid($submissionUuid);

        return $submission === null ? null : $this->receipts->find($submission);
    }
}
