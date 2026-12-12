<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Type;

use Yiggle\Hive\Form\Domain\Mail\LifecycleMailTypeInterface;
use Yiggle\Hive\Form\Domain\Mail\RegistrationMailType;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * @internal
 */
final readonly class RegistrationMailTypes implements LifecycleMailTypeProviderInterface
{
    #[\Override]
    public function mailTypes(): iterable
    {
        return RegistrationMailType::cases();
    }

    #[\Override]
    public function appliesToSubmission(LifecycleMailTypeInterface $type, SubmissionInterface $submission): bool
    {
        return $type === RegistrationMailType::RegistrationCancelled && $submission->getStatus() === SubmissionStatus::Cancelled;
    }
}
