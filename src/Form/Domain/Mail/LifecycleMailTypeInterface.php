<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Mail;

/**
 * Configured per form under its key (see MailSettings); the provider that registers it decides whether it still fits a
 * submission.
 *
 * @api
 */
interface LifecycleMailTypeInterface
{
    /**
     * Used in the stored form settings, the notification log and translations.
     */
    public function key(): string;

    /**
     * The mail waits for the configured number of hours after the submission was created.
     */
    public function isDelayed(): bool;
}
