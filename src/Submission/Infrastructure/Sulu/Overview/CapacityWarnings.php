<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Overview;

use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\OverviewWarning;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;

/**
 * Warns when the maximum number of registrations is reached; the closing date is the form's own warning.
 *
 * @internal
 */
final readonly class CapacityWarnings implements FormOverviewWarningsInterface
{
    public function __construct(
        private CapacityService $capacity,
    ) {
    }

    #[\Override]
    public function warnings(WizardFormInterface $form): array
    {
        $places = $this->capacity->places($form);
        if ($places['max'] === null || $places['taken'] < $places['max']) {
            return [];
        }

        return [new OverviewWarning('yiggle_form_wizard.form.overview.warnings.full', FormSettingsTab::SETTINGS, 'form.registering', [
            'max' => $places['max'],
        ])];
    }
}
