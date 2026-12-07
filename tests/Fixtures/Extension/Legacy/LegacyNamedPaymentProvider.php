<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Extension\Legacy;

use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\AsPaymentProvider;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderInterface;
use Yiggle\Hive\Commerce\Domain\Model\PaymentStatus;
use Yiggle\Hive\Commerce\Domain\Model\SubmissionPayment;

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
