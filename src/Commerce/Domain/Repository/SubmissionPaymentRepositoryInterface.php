<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Payment attempts of submissions. The submission does not know its payments; Commerce looks them up here.
 *
 * @api
 * @use-only
 */
interface SubmissionPaymentRepositoryInterface
{
    /**
     * Persists a new attempt; the caller flushes (saving the submission flushes it too).
     */
    public function add(SubmissionPayment $payment): void;

    /**
     * @return list<SubmissionPayment> every attempt of the submission, oldest first
     */
    public function paymentsOf(WizardSubmissionInterface $submission): array;

    /**
     * The most recent attempt, or null when the submission has none.
     */
    public function latestOf(WizardSubmissionInterface $submission): ?SubmissionPayment;

    public function findByProviderReference(string $providerReference): ?SubmissionPayment;

    /**
     * Moves the stored status from $from to $to only while it still is $from, so a webhook and the customer's
     * return that see the same provider change at the same moment apply it once.
     *
     * @return bool false when another request changed the status first
     */
    public function claimTransition(SubmissionPayment $payment, PaymentStatus $from, PaymentStatus $to): bool;

    /**
     * Payments started in the window that never got a final status, which usually means a missed webhook.
     */
    public function countOpen(\DateTimeImmutable $createdAfter, \DateTimeImmutable $createdBefore): int;
}
