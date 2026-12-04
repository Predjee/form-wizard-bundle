<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;

/**
 * An admin change to a discount code or series, written to Sulu's activity log (ADR 004). Not a bundle domain event
 * (ADR 002): it is collected by the admin message handlers and dispatched by Sulu after the flush.
 *
 * @internal
 */
abstract class CommerceActivityEvent extends DomainEvent
{
    public function __construct(
        private readonly string $uuid,
        private readonly string $title,
    ) {
        parent::__construct();
    }

    public function getResourceId(): string
    {
        return $this->uuid;
    }

    public function getResourceTitle(): ?string
    {
        return $this->title;
    }

    public function getResourceSecurityContext(): ?string
    {
        return CommerceAdminKeys::SECURITY_CONTEXT;
    }
}
