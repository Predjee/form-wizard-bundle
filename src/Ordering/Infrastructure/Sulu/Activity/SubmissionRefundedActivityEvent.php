<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Sulu\Activity;

use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * @internal
 */
final class SubmissionRefundedActivityEvent extends OrderingActivityEvent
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
