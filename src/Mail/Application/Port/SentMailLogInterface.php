<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Port;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Keeps each notification type to a single delivery per submission, also across workers.
 * A notification is claimed before sending and marked sent after; a claim that is never marked sent (the worker died)
 * can be claimed again once it is older than {@see self::STALE_CLAIM_MINUTES}.
 *
 * @internal
 */
interface SentMailLogInterface
{
    public const int STALE_CLAIM_MINUTES = 15;

    /**
     * Reserves the notification; returns false when it was sent or another worker holds a recent claim.
     */
    public function claim(WizardSubmissionInterface $submission, string $type): bool;

    /**
     * Records that the claimed notification went out.
     */
    public function markSent(WizardSubmissionInterface $submission, string $type): void;

    /**
     * Frees a reservation after sending failed or there was nothing to send, so a retry can send it.
     */
    public function release(WizardSubmissionInterface $submission, string $type): void;
}
