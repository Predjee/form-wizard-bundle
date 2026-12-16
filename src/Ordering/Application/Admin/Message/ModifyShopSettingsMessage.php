<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Message;

/**
 * The handler returns the settings.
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
