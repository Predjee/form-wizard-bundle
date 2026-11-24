<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Application\Queue;

/**
 * @internal
 */
final readonly class FailedMessage
{
    public function __construct(
        public string $id,
        public string $messageClass,
        public ?string $submissionUuid,
        public ?string $mailType,
        public ?string $error,
        public ?string $errorClass,
        public ?\DateTimeImmutable $failedAt,
        public int $retries,
    ) {
    }
}
