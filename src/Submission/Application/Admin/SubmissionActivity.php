<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * An admin change to a submission for the activity log (ADR 004). Carries the uuid and the form title instead of
 * the submission, so a removed submission can still be described.
 *
 * @internal
 */
final readonly class SubmissionActivity
{
    private function __construct(
        public SubmissionActivityType $type,
        public string $submissionUuid,
        public string $formTitle,
    ) {
    }

    public static function modified(WizardSubmissionInterface $submission): self
    {
        return new self(SubmissionActivityType::Modified, $submission->getUuid(), $submission->getForm()->getTitle());
    }

    public static function removed(WizardSubmissionInterface $submission): self
    {
        return new self(SubmissionActivityType::Removed, $submission->getUuid(), $submission->getForm()->getTitle());
    }
}
