<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Domain\Notification;

use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;

/**
 * A customer mail that follows the submission lifecycle, configured per form under its key (see MailSettings).
 */
interface LifecycleMailTypeInterface
{
    /**
     * Stable key used in the stored form settings, the notification log and translations.
     */
    public function key(): string;

    /**
     * Whether the mail still fits the submission when it is about to be sent.
     */
    public function appliesToSubmission(WizardSubmissionInterface $submission): bool;

    /**
     * Whether the mail waits for the configured number of hours after the submission was created.
     */
    public function isDelayed(): bool;
}
