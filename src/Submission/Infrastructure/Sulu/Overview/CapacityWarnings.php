<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Overview;

use Yiggle\Hive\Form\Application\Admin\Overview\FormOverview;
use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewWarningsInterface;
use Yiggle\Hive\Form\Application\Admin\Overview\OverviewWarning;
use Yiggle\Hive\Form\Application\Admin\Settings\FormSettingsTab;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;

/**
 * Warns when the maximum number of registrations is reached, and when a payment that came in late took more places
 * than there are, on the form or on a choice; the closing date is the form's own warning.
 *
 * @internal
 */
final readonly class CapacityWarnings implements FormOverviewWarningsInterface
{
    private const string PREFIX = 'yiggle_hive.form.overview.warnings.';

    private const string SECTION = 'form.registering';

    public function __construct(
        private CapacityService $capacity,
    ) {
    }

    #[\Override]
    public function warnings(FormInterface $form): array
    {
        $warnings = [];
        $places = $this->capacity->places($form);
        if ($places['max'] !== null && $places['taken'] > $places['max']) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'over_limit', FormSettingsTab::SETTINGS, self::SECTION, [
                'max' => $places['max'],
                'over' => $places['taken'] - $places['max'],
            ]);
        } elseif ($places['max'] !== null && $places['taken'] === $places['max']) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'full', FormSettingsTab::SETTINGS, self::SECTION, [
                'max' => $places['max'],
            ]);
        }

        $optionsOver = \count(array_filter(
            $this->capacity->optionPlaces($form),
            static fn (array $option): bool => $option['taken'] > $option['capacity'],
        ));
        if ($optionsOver > 0) {
            $warnings[] = new OverviewWarning(self::PREFIX . 'options_over_limit', FormOverview::STEPS_TAB, parameters: [
                'count' => $optionsOver,
            ]);
        }

        return $warnings;
    }
}
