<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Type;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Contributes lifecycle mail types to the registry; implement it to add mails for your own lifecycle states.
 *
 * @api
 */
#[AutoconfigureTag(self::TAG)]
interface LifecycleMailTypeProviderInterface
{
    public const string TAG = 'yiggle_form_wizard.lifecycle_mail_type_provider';

    /**
     * @return iterable<LifecycleMailTypeInterface>
     */
    public function mailTypes(): iterable;

    /**
     * Whether one of this provider's mails still fits the submission when it is about to be sent.
     */
    public function appliesToSubmission(LifecycleMailTypeInterface $type, WizardSubmissionInterface $submission): bool;
}
