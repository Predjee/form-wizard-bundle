<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Legacy;

use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\AsPaymentProvider;

/**
 * A host payment provider registered with the 0.5 attribute name, which stays working until 2.0.
 */
#[AsPaymentProvider(self::ALIAS)]
final class LegacyNamedPaymentProvider implements PaymentProviderInterface
{
    public const string ALIAS = 'acme_legacy_named';

    #[\Override]
    public function isEnabled(): bool
    {
        return true;
    }

    #[\Override]
    public function startPayment(SubmissionPayment $payment): ?string
    {
        return null;
    }

    #[\Override]
    public function fetchStatus(string $transactionId): PaymentStatus
    {
        return PaymentStatus::Open;
    }
}
