<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;

/**
 * An admin change to a form, written to Sulu's activity log (ADR 004). Not a bundle domain event (ADR 002): it is
 * collected by the admin message handlers and dispatched by Sulu after the flush.
 *
 * Carries the uuid and title instead of the form, so a removed form can still be described.
 *
 * @internal
 */
abstract class WizardFormActivityEvent extends DomainEvent
{
    /**
     * @param array<string, mixed>|null $payload
     */
    public function __construct(
        private readonly string $formUuid,
        private readonly string $formTitle,
        private readonly ?array $payload = null,
    ) {
        parent::__construct();
    }

    public function getEventPayload(): ?array
    {
        return $this->payload;
    }

    public function getResourceKey(): string
    {
        return FormAdminKeys::RESOURCE_KEY;
    }

    public function getResourceId(): string
    {
        return $this->formUuid;
    }

    public function getResourceTitle(): ?string
    {
        return $this->formTitle;
    }

    public function getResourceSecurityContext(): ?string
    {
        return FormAdminPermissions::SECURITY_CONTEXT;
    }
}
