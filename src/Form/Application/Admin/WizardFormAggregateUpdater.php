<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Admin;

use Yiggle\FormWizardBundle\Form\Application\Admin\Settings\FormSettingsSections;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * The admin form editor's save use case: settings, structure, then the sections of other contexts.
 * The caller only saves the form.
 *
 * @internal
 */
final readonly class WizardFormAggregateUpdater
{
    public function __construct(
        private FormStructureSynchronizer $structure,
        private FormSettingsMapper $settings = new FormSettingsMapper(),
        private FormSettingsSections $sections = new FormSettingsSections(),
    ) {
    }

    /**
     * @param array<string, mixed> $payload the raw request, for the sections of other contexts
     */
    public function apply(WizardFormInterface $form, WizardFormAggregateInput $input, array $payload = []): void
    {
        $this->settings->apply($form, $input);

        if ($input->steps !== null) {
            $this->structure->sync($form, array_values($input->steps));
        }

        $this->sections->write($form, $payload);
    }
}
