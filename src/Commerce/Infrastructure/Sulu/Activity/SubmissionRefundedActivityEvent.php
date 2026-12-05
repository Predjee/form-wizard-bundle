<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Activity;

use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * Money of a submission was refunded from the admin; logged on the submission.
 *
 * @internal
 */
final class SubmissionRefundedActivityEvent extends CommerceActivityEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        string $submissionUuid,
        string $formTitle,
        private readonly array $payload,
    ) {
        parent::__construct($submissionUuid, $formTitle);
    }

    public function getEventType(): string
    {
        return 'refunded';
    }

    public function getEventPayload(): array
    {
        return $this->payload;
    }

    public function getResourceKey(): string
    {
        return SubmissionAdminKeys::RESOURCE_KEY;
    }
}
