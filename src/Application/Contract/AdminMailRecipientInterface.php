<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Contract;

interface AdminMailRecipientInterface
{
    /**
     * Email address of the admin user making the current request, or null when unknown.
     */
    public function current(): ?string;
}
