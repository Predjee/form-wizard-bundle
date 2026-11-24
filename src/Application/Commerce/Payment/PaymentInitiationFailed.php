<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Commerce\Payment;

/** @internal */
final class PaymentInitiationFailed extends \RuntimeException
{
    public function __construct(
        public readonly string $submissionUuid,
        \Throwable $previous
    ) {
        parent::__construct('Payment initiation failed.', 0, $previous);
    }
}
