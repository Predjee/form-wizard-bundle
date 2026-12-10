<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Adds template context and text variables to submission mails.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface MailContextProviderInterface
{
    public const string TAG = 'yiggle_hive.mail_context_provider';

    /**
     * @return array<string, mixed> Twig context of the mail template
     */
    public function context(WizardFormInterface $form, WizardSubmissionInterface $submission, bool $statusMail): array;

    /**
     * @return array<string, string> variables for subject and intro text, keyed by name
     */
    public function variables(WizardFormInterface $form, WizardSubmissionInterface $submission): array;
}
