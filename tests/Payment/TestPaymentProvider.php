<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Payment;

use Yiggle\FormWizardBundle\Domain\Contract\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Domain\Entity\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

final class TestPaymentProvider implements PaymentProviderInterface
{
    public PaymentStatus $status = PaymentStatus::Pending;

    public bool $failStart = false;

    public bool $failFetch = false;

    /**
     * @var list<string>
     */
    public array $startedSubmissions = [];

    public function getAlias(): string
    {
        return 'test';
    }

    public function isEnabled(): bool
    {
        return true;
    }

    public function startPayment(SubmissionPayment $payment): string
    {
        $this->startedSubmissions[] = $payment->getSubmission()->getUuid();
        if ($this->failStart) {
            throw new \RuntimeException('Test payment failure.');
        }

        $payment->setProviderReference('transaction-' . count($this->startedSubmissions));
        $this->status = PaymentStatus::Open;

        return 'https://payments.example/checkout';
    }

    public function fetchStatus(string $transactionId): PaymentStatus
    {
        if ($this->failFetch) {
            throw new \RuntimeException('Test provider outage.');
        }

        return $this->status;
    }
}
