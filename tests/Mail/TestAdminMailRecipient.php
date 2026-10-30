<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Mail;

use Yiggle\FormWizardBundle\Application\Contract\AdminMailRecipientInterface;

final class TestAdminMailRecipient implements AdminMailRecipientInterface
{
    public ?string $email = 'editor@example.test';

    public function current(): ?string
    {
        return $this->email;
    }
}
