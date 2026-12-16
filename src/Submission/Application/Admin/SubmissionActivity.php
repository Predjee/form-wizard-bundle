<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Admin;

use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Carries the uuid and form title instead of the submission, so a removed submission can still be described.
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

    public static function modified(SubmissionInterface $submission): self
    {
        return new self(SubmissionActivityType::Modified, $submission->getUuid(), $submission->getForm()->getTitle());
    }

    public static function cancelled(SubmissionInterface $submission): self
    {
        return new self(SubmissionActivityType::Cancelled, $submission->getUuid(), $submission->getForm()->getTitle());
    }

    public static function removed(SubmissionInterface $submission): self
    {
        return new self(SubmissionActivityType::Removed, $submission->getUuid(), $submission->getForm()->getTitle());
    }
}
