<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Infrastructure\Sulu\Activity;

use Yiggle\Hive\Commerce\Application\Admin\CommerceAdminKeys;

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

    // The payload holds the old and new bank account, so only those who may see the settings see the entry.
    #[\Override]
    public function getResourceSecurityContext(): string
    {
        return CommerceAdminKeys::SHOP_SETTINGS_SECURITY_CONTEXT;
    }
}
