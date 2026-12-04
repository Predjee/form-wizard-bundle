<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Port;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Sends the mails of a finished submission: the organisation mail and the customer confirmation, each unless the form
 * disables it.
 *
 * @api
 * @use-only
 */
interface SubmissionMailerInterface
{
    public function sendSubmissionMails(WizardFormInterface $wizard, WizardSubmissionInterface $submission): void;

    /**
     * Sends the organisation and the customer mail of a sample submission to one address.
     *
     * @return int number of mails sent
     */
    public function sendTestMails(WizardSubmissionInterface $sample, string $to): int;
}
