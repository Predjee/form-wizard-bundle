<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
interface StatusMailerInterface
{
    public function sendStatusMail(SubmissionInterface $submission, LifecycleMailTypeInterface $type): bool;
}
