<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Application\Port;

/**
 * @internal
 */
interface AdminMailRecipientInterface
{
    /**
     * Email address of the admin user making the current request, or null when unknown.
     */
    public function current(): ?string;
}
