<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Sends the mails of a finished submission: the organisation mail and the customer confirmation, each unless the form
 * disables it.
 *
 * @api
 * @use-only
 */
interface SubmissionMailerInterface
{
    public function sendSubmissionMails(FormInterface $wizard, SubmissionInterface $submission): void;

    /**
     * Sends the organisation and the customer mail of a sample submission to one address.
     *
     * @return int number of mails sent
     */
    public function sendTestMails(SubmissionInterface $sample, string $to): int;
}
