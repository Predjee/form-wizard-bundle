<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Event;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * A submission was stored, before mails, webhooks or payment start. Dispatched synchronously in the request by
 * `WizardSubmissionCreator`; the status is `completed`, or `awaiting_payment` when a completion gate holds it.
 * `$payload` is the submitted data as entered, before uploads were finalised.
 *
 * @api
 */
final readonly class WizardSubmissionCreatedEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public WizardFormInterface $form,
        public WizardSubmissionInterface $submission,
        public array $payload,
    ) {
    }
}
