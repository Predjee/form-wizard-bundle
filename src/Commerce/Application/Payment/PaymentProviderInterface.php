<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;

/**
 * @api
 */
interface PaymentProviderInterface
{
    public function isEnabled(): bool;

    /**
     * Starts the attempt at the provider and returns the checkout URL. Implementations store the provider's
     * transaction id with `$payment->setProviderReference()` and may store the redirect URL they used.
     */
    public function startPayment(SubmissionPayment $payment): ?string;

    public function fetchStatus(string $transactionId): PaymentStatus;
}
