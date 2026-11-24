<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Contract\Payment;

use Yiggle\FormWizardBundle\Domain\Entity\SubmissionPayment;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentStatus;

interface PaymentProviderInterface
{
    public function getAlias(): string;

    public function isEnabled(): bool;

    /**
     * Starts the attempt at the provider and returns the checkout URL. Implementations store the provider's
     * transaction id with `$payment->setProviderReference()` and may store the redirect URL they used.
     */
    public function startPayment(SubmissionPayment $payment): ?string;

    public function fetchStatus(string $transactionId): PaymentStatus;
}
