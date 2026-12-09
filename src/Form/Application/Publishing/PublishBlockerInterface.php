<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Publishing;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Yiggle\Hive\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * Lets another context keep an online form from a state in which visitors cannot finish it (ADR 025), such as a form
 * paid online without a payment provider that is ready. Asked after a settings save, on the saved state.
 *
 * @internal
 */
#[AutoconfigureTag(self::TAG)]
interface PublishBlockerInterface
{
    public const string TAG = 'yiggle_hive.publish_blocker';

    /**
     * @param bool $goingOnline whether this save takes the form online, or keeps an online form online
     * @return InvalidWizardDefinition|null the error to show at the setting that caused it, null when visitors can finish
     */
    public function blocks(WizardFormInterface $form, bool $goingOnline): ?InvalidWizardDefinition;
}
