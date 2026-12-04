<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Admin\Message;

/**
 * Saves the admin's shop settings. Handled on `sulu_message_bus`; the handler returns the settings.
 *
 * @internal
 */
final readonly class ModifyShopSettingsMessage
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public array $data,
    ) {
    }
}
