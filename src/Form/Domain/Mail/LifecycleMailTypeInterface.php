<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Domain\Mail;

/**
 * A customer mail that follows the submission lifecycle, configured per form under its key (see MailSettings).
 * Whether it still fits a submission is decided by the provider that registers it.
 *
 * @api
 */
interface LifecycleMailTypeInterface
{
    /**
     * Stable key used in the stored form settings, the notification log and translations.
     */
    public function key(): string;

    /**
     * Whether the mail waits for the configured number of hours after the submission was created.
     */
    public function isDelayed(): bool;
}
