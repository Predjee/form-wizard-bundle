<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Kernel\Mail;

use Yiggle\Hive\Mail\Application\Port\AdminMailRecipientInterface;

final class TestAdminMailRecipient implements AdminMailRecipientInterface
{
    public ?string $email = 'editor@example.test';

    public function current(): ?string
    {
        return $this->email;
    }
}
