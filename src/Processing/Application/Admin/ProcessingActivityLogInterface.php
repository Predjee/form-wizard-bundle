<?php

declare(strict_types=1);

namespace Yiggle\Hive\Processing\Application\Admin;

/**
 * @internal
 */
interface ProcessingActivityLogInterface
{
    public function failedMessageRemoved(string $messageId): void;
}
