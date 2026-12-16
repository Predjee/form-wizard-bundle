<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Yiggle\Hive\Processing\Application\Admin\ProcessingAdminKeys;

/**
 * @internal
 */
final class FailedMessageRemovedActivityEvent extends DomainEvent
{
    public function __construct(
        private readonly string $messageId,
    ) {
        parent::__construct();
    }

    public function getEventType(): string
    {
        return 'removed';
    }

    public function getResourceKey(): string
    {
        return ProcessingAdminKeys::RESOURCE_KEY_FAILED_MESSAGES;
    }

    public function getResourceId(): string
    {
        return $this->messageId;
    }

    public function getResourceTitle(): string
    {
        return $this->messageId;
    }

    public function getResourceSecurityContext(): string
    {
        return ProcessingAdminKeys::SECURITY_CONTEXT;
    }
}
