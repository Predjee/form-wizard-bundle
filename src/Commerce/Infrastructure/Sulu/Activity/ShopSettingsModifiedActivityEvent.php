<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Activity;

use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;

/**
 * A save of the shop settings; the payload keeps the old and new value of every changed setting (ADR 021).
 *
 * @internal
 */
final class ShopSettingsModifiedActivityEvent extends CommerceActivityEvent
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        string $id,
        string $title,
        private readonly array $payload,
    ) {
        parent::__construct($id, $title);
    }

    public function getEventType(): string
    {
        return 'modified';
    }

    public function getEventPayload(): array
    {
        return $this->payload;
    }

    public function getResourceKey(): string
    {
        return CommerceAdminKeys::RESOURCE_KEY_SHOP_SETTINGS;
    }
}
