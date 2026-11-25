<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Payment;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal
 */
interface PaymentRetryUrlGeneratorInterface
{
    /**
     * Absolute, signed URL where the customer can pay again, or null when it cannot be built.
     */
    public function generate(WizardSubmissionInterface $submission): ?string;
}
