<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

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
