<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Payment;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Payment\PaymentProviderInterface;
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

    public function startPayment(WizardSubmissionInterface $submission): string
    {
        $this->startedSubmissions[] = $submission->getUuid();
        if ($this->failStart) {
            throw new \RuntimeException('Test payment failure.');
        }

        $submission->setProvider('test');
        $submission->setPaymentReference('transaction-' . count($this->startedSubmissions));
        $submission->setStatus(PaymentStatus::Open);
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
