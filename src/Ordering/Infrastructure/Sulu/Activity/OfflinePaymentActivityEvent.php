<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Sulu\Activity;

use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * An editor marked the payment of a submission as received, or took that back; logged on the submission, for
 * whoever may see its submissions.
 *
 * @internal
 */
final class OfflinePaymentActivityEvent extends OrderingActivityEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private readonly string $eventType,
        string $submissionUuid,
        string $formTitle,
        private readonly array $payload,
    ) {
        parent::__construct($submissionUuid, $formTitle);
    }

    public function getEventType(): string
    {
        return $this->eventType;
    }

    public function getEventPayload(): array
    {
        return $this->payload;
    }

    public function getResourceKey(): string
    {
        return SubmissionAdminKeys::RESOURCE_KEY;
    }

    #[\Override]
    public function getResourceSecurityContext(): string
    {
        return SubmissionAdminKeys::SECURITY_CONTEXT;
    }
}
