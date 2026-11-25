<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\Kernel\Mail;

use Yiggle\FormWizardBundle\Mail\Application\Port\AdminMailRecipientInterface;

final class TestAdminMailRecipient implements AdminMailRecipientInterface
{
    public ?string $email = 'editor@example.test';

    public function current(): ?string
    {
        return $this->email;
    }
}
