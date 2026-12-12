<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
interface CustomerMailerInterface
{
    /**
     * The address the confirmation goes to, or null when the form has no (valid) customer address.
     */
    public function customerAddress(SubmissionInterface $submission): ?string;

    /**
     * Sends the confirmation to the customer; returns false when there is no customer address or mail.
     */
    public function sendCustomerMail(SubmissionInterface $submission): bool;
}
