<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
interface CustomerMailerInterface
{
    public function customerAddress(SubmissionInterface $submission): ?string;

    public function sendCustomerMail(SubmissionInterface $submission): bool;
}
