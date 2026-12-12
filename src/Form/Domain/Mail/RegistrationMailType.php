<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Mail;

/**
 * Customer mails about the registration itself rather than its payment.
 *
 * @internal
 */
enum RegistrationMailType: string implements LifecycleMailTypeInterface
{
    case RegistrationCancelled = 'registration_cancelled';

    #[\Override]
    public function key(): string
    {
        return $this->value;
    }

    #[\Override]
    public function isDelayed(): bool
    {
        return false;
    }
}
