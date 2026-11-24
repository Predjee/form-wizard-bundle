<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Commerce\Contract;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

interface PaymentRetryUrlGeneratorInterface
{
    /**
     * Absolute, signed URL where the customer can pay again, or null when it cannot be built.
     */
    public function generate(WizardSubmissionInterface $submission): ?string;
}
