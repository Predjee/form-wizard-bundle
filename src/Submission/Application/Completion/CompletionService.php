<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Completion;

use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Shared\Application\Check\Misconfiguration;
use Yiggle\Hive\Submission\Application\Capacity\CapacityExceeded;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;
use Yiggle\Hive\Submission\Application\Flow\SubmittedDataRejected;
use Yiggle\Hive\Submission\Application\Message\CompleteSubmission;
use Yiggle\Hive\Submission\Application\Receipt\NoStoredReceipts;
use Yiggle\Hive\Submission\Application\Receipt\StoredReceiptsInterface;
use Yiggle\Hive\Submission\Application\Security\CaptchaVerifierInterface;
use Yiggle\Hive\Submission\Application\Summary\AnswerSummary;
use Yiggle\Hive\Submission\Application\Summary\AnswerSummaryBuilder;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Repository\SubmissionRepositoryInterface;

/**
 * Decides availability, captcha, completion and held results of a website form. The flow driver in
 * UserInterface translates the neutral outcomes into responses.
 *
 * @internal
 */
final readonly class CompletionService
{
    public function __construct(
        private MessageBusInterface $bus,
        private CompletionStateInterface $completionState,
        private CompletionGateInterface $completionGate,
        private SubmissionRepositoryInterface $submissions,
        private AnswerSummaryBuilder $answerSummaries,
        private ?CaptchaVerifierInterface $captcha = null,
        private ?CapacityService $capacity = null,
        private StoredReceiptsInterface $receipts = new NoStoredReceipts(),
    ) {
    }

    /**
     * @return string|null the reason the form takes no submissions, or null when it does
     */
    public function unavailability(FormInterface $form): ?string
    {
        return $this->capacity?->unavailability($form);
    }

    /**
     * @return string|null the request field holding the captcha answer, or null when no captcha applies
     */
    public function captchaResponseField(FormInterface $form): ?string
    {
        return $this->captcha !== null && $form->isCaptchaEnabled() ? $this->captcha->responseField() : null;
    }

    public function passesCaptcha(FormInterface $form, ?string $token, ?string $clientIp): bool
    {
        if ($this->captchaResponseField($form) === null) {
            return true;
        }

        return $token !== null && $this->captcha?->verify($token, $clientIp) === true;
    }

    /**
     * Spam looks like the normal success to the sender, but nothing is stored or mailed.
     */
    public function discard(FormInterface $form): void
    {
        $this->completionState->markCompleted($form->getUuid());
    }

    /**
     * An editor's preview finishes like the real form, but nothing is stored.
     */
    public function completePreview(FormInterface $form, SubmissionFlowData $data, ReceiptInterface $receipt): void
    {
        $this->completionState->markCompleted(
            $form->getUuid(),
            self::showsSummary($form) ? new CompletionSummary($this->answerSummaries->ofForm($form, $data->steps), $receipt) : null,
        );
    }

    public function complete(
        FormInterface $form,
        SubmissionFlowData $data,
        string $currency,
        ?string $returnUrl,
        ReceiptInterface $summary,
    ): CompletionOutcome {
        $id = $form->getUuid();

        try {
            $result = $this->dispatch(new CompleteSubmission(
                form: $form,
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

        if (self::showsSummary($form)) {
            $this->completionState->storeSummary($id, $this->summaryOf($result->submissionId, $summary));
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
     * @return HeldResult|null null when no submission is held for this form
     */
    public function heldResult(FormInterface $form, bool $refresh, ?string $retryToken): ?HeldResult
    {
        $id = $form->getUuid();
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
                $retried = $this->retry($form, $submission);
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
    private function heldStatus(string $formId, SubmissionInterface $submission, bool $refresh): CompletionStatus
    {
        try {
            $status = $this->completionState->consumeHeldStatus($formId);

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
    private function retry(FormInterface $form, SubmissionInterface $submission): HeldResult|CompletionStatus
    {
        try {
            $redirectUrl = $this->completionGate->start($form, $submission);
            $this->completionState->markHeldResult($form->getUuid(), $submission->getUuid(), CompletionStatus::Pending);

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
    private function dispatch(CompleteSubmission $message): CompletionResult
    {
        try {
            $envelope = $this->bus->dispatch($message);
        } catch (HandlerFailedException $exception) {
            throw $exception->getPrevious() ?? $exception;
        }

        $result = $envelope->last(HandledStamp::class)?->getResult();
        if (! $result instanceof CompletionResult) {
            throw Misconfiguration::synchronousMessage(CompleteSubmission::class);
        }

        return $result;
    }

    private static function showsSummary(FormInterface $form): bool
    {
        return $form->getShowSummary() && ! $form->getCompletionMessages()->sendsVisitorsAway();
    }

    /**
     * The answers as stored and the receipt as placed; the flow's receipt when the submission has none.
     */
    private function summaryOf(string $submissionUuid, ReceiptInterface $flowReceipt): CompletionSummary
    {
        $submission = $this->submissions->findByUuid($submissionUuid);
        if ($submission === null) {
            return new CompletionSummary(new AnswerSummary([]), $flowReceipt);
        }

        return new CompletionSummary($this->answerSummaries->ofSubmission($submission), $this->receipts->find($submission) ?? $flowReceipt);
    }
}
