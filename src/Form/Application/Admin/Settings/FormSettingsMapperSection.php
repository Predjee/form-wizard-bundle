<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin\Settings;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * A bundle section whose values the form resource and FormSettingsMapper still read and write.
 *
 * @internal
 */
abstract readonly class FormSettingsMapperSection implements FormSettingsSectionInterface
{
    #[\Override]
    public function isAvailable(): bool
    {
        return true;
    }

    // TODO FW-948b: each section reads and writes its own values; this base class goes.
    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
    }
}
