<?php

declare(strict_types=1);

namespace Yiggle\Hive\Notification\Application\Mail\Port;

/**
 * @internal
 */
interface AdminMailRecipientInterface
{
    public function current(): ?string;
}
