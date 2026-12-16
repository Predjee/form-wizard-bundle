<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * One by one, so each can be logged on its own.
 *
 * @internal
 */
interface ConfirmationMailerInterface
{
    public function sendAdminMail(SubmissionInterface $submission): void;

    public function sendCustomerConfirmation(SubmissionInterface $submission): void;
}
