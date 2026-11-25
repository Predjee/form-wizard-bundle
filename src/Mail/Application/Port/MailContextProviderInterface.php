<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Port;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Adds template context and text variables to submission mails.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface MailContextProviderInterface
{
    public const string TAG = 'yiggle_form_wizard.mail_context_provider';

    /**
     * @return array<string, mixed> Twig context of the mail template
     */
    public function context(WizardFormInterface $form, WizardSubmissionInterface $submission, bool $statusMail): array;

    /**
     * @return array<string, string> variables for subject and intro text, keyed by name
     */
    public function variables(WizardFormInterface $form, WizardSubmissionInterface $submission): array;
}
