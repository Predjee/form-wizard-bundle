<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Port;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Keeps each notification type to a single delivery per submission, also across workers.
 *
 * @internal
 */
interface SentMailLogInterface
{
    /**
     * Reserves the notification; returns false when it was already sent or reserved.
     */
    public function claim(WizardSubmissionInterface $submission, string $type): bool;

    /**
     * Frees a reservation after sending failed, so a retry can send it.
     */
    public function release(WizardSubmissionInterface $submission, string $type): void;
}
