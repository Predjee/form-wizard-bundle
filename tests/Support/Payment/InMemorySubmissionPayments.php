<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Payment;

use Yiggle\Hive\Payment\Application\Export\LatestPaymentStatusesInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPaymentInterface;
use Yiggle\Hive\Payment\Domain\Repository\SubmissionPaymentStoreInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

final class InMemorySubmissionPayments implements SubmissionPaymentStoreInterface, LatestPaymentStatusesInterface
{
    /**
     * Payments listed here lose the claim, as if a concurrent request changed their status first.
     *
     * @var list<SubmissionPaymentInterface>
     */
    public array $claimedElsewhere = [];

    /**
     * @var list<SubmissionPaymentInterface>
     */
    private array $payments = [];

    /**
     * Shorthand for tests: stores the attempts in the given order and returns the repository.
     */
    public static function with(SubmissionPayment ...$payments): self
    {
        $repository = new self();
        foreach ($payments as $payment) {
            $repository->add($payment);
        }

        return $repository;
    }

    #[\Override]
    public function add(SubmissionPayment $payment): void
    {
        if (! \in_array($payment, $this->payments, true)) {
            $this->payments[] = $payment;
        }
    }

    #[\Override]
    public function paymentsOf(SubmissionInterface $submission): array
    {
        return array_values(array_filter($this->payments, static fn (SubmissionPaymentInterface $payment): bool => $payment->getSubmission() === $submission));
    }

    #[\Override]
    public function latestOf(SubmissionInterface $submission): ?SubmissionPaymentInterface
    {
        $payments = $this->paymentsOf($submission);

        return $payments === [] ? null : $payments[array_key_last($payments)];
    }

    #[\Override]
    public function latestStatusesOf(array $submissionUuids): array
    {
        $latest = [];
        foreach ($this->payments as $payment) {
            $uuid = $payment->getSubmission()->getUuid();
            if (\in_array($uuid, $submissionUuids, true)) {
                $latest[$uuid] = $payment->getStatus();
            }
        }

        return $latest;
    }

    #[\Override]
    public function findByProviderReference(string $providerReference): ?SubmissionPaymentInterface
    {
        return array_find($this->payments, static fn (SubmissionPaymentInterface $payment): bool => $payment->getProviderReference() === $providerReference);
    }

    #[\Override]
    public function claimTransition(SubmissionPayment $payment, PaymentStatus $from, PaymentStatus $to): bool
    {
        return $payment->getStatus() === $from && ! \in_array($payment, $this->claimedElsewhere, true);
    }

    #[\Override]
    public function countOpen(\DateTimeImmutable $createdAfter, \DateTimeImmutable $createdBefore): int
    {
        return \count(array_filter($this->payments, static fn (SubmissionPaymentInterface $payment): bool => \in_array($payment->getStatus(), [PaymentStatus::Open, PaymentStatus::Pending], true)
            && $payment->getProviderReference() !== null
            && $payment->getCreatedAt() >= $createdAfter
            && $payment->getCreatedAt() < $createdBefore));
    }
}
