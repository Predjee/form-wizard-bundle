<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Application\Payload;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Adds fields to the `submission` object of a webhook payload, after `status`.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface WebhookSubmissionFieldsInterface
{
    public const string TAG = 'yiggle_form_wizard.webhook_submission_fields';

    /**
     * @return array<string, scalar|null>
     */
    public function fields(WizardSubmissionInterface $submission): array;
}
