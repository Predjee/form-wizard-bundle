<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Each unless the form disables it.
 *
 * @api
 * @use-only
 */
interface SubmissionMailerInterface
{
    public function sendSubmissionMails(FormInterface $form, SubmissionInterface $submission): void;

    /**
     * @return int number of mails sent
     */
    public function sendTestMails(SubmissionInterface $sample, string $to): int;
}
