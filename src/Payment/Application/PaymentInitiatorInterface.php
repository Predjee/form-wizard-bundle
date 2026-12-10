<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
interface PaymentInitiatorInterface
{
    /**
     * @return string the checkout URL to redirect the visitor to
     */
    public function startPayment(
        FormInterface $wizard,
        SubmissionInterface $submission
    ): string;
}
