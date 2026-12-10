<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Extension\Upgraded;

use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentStatus;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\SubmissionPayment;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\AsPaymentProvider;

/**
 * A host payment provider written against the names from before the rename to Yiggle Hive.
 */
#[AsPaymentProvider(self::ALIAS)]
final class UpgradedNamedPaymentProvider implements PaymentProviderInterface
{
    public const string ALIAS = 'acme_upgraded_named';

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
