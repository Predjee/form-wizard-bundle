<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Kernel\Notification;

use Yiggle\Hive\Notification\Application\Mail\Port\AdminMailRecipientInterface;

final class TestAdminMailRecipient implements AdminMailRecipientInterface
{
    public ?string $email = 'editor@example.test';

    public function current(): ?string
    {
        return $this->email;
    }
}
