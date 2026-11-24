<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Mail;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\FormWizardBundle\Domain\Notification\LifecycleMailTypeInterface;

/**
 * Contributes lifecycle mail types to the registry; implement it to add mails for your own lifecycle states.
 */
#[AutoconfigureTag(self::TAG)]
interface LifecycleMailTypeProviderInterface
{
    public const string TAG = 'yiggle_form_wizard.lifecycle_mail_type_provider';

    /**
     * @return iterable<LifecycleMailTypeInterface>
     */
    public function mailTypes(): iterable;
}
