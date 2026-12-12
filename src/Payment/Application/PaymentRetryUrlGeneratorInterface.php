<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
interface PaymentRetryUrlGeneratorInterface
{
    /**
     * Absolute, signed URL where the customer can pay again, or null when it cannot be built.
     */
    public function generate(SubmissionInterface $submission): ?string;
}
