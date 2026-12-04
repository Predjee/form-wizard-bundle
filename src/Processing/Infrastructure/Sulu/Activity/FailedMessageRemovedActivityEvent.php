<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingAdminKeys;

/**
 * A failed background message removed from the Processing dashboard, written to Sulu's activity log (ADR 004).
 *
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
