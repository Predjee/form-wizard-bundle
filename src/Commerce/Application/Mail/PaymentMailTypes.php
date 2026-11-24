<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Mail;

use Yiggle\FormWizardBundle\Application\Mail\LifecycleMailTypeProviderInterface;
use Yiggle\FormWizardBundle\Domain\Notification\StatusMailType;

/**
 * Commerce mails: payment failed and payment reminder.
 */
final readonly class PaymentMailTypes implements LifecycleMailTypeProviderInterface
{
    public function mailTypes(): iterable
    {
        return StatusMailType::cases();
    }
}
