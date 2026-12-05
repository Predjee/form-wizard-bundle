<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;
use Yiggle\FormWizardBundle\Submission\Domain\Model\ItemReference;
use Yiggle\FormWizardBundle\Submission\Domain\Repository\ReservationRepositoryInterface;

/**
 * Places per option with places, for the option's setting in the form builder: "12 of 50 taken, 3 waiting for
 * payment". Taken counts paid and free submissions; waiting counts places held for an open payment.
 *
 * @internal
 */
final readonly class OptionPlaces
{
    public function __construct(
        private CapacityService $capacity,
        private ReservationRepositoryInterface $reservations,
        private ClockInterface $clock = new NativeClock(),
    ) {
    }

    /**
     * @return array<string, array<string, array{taken: int, waiting: int}>> per step field uuid and option value
     */
    public function of(WizardFormInterface $form): array
    {
        $places = $this->capacity->optionPlaces($form);
        if ($places === []) {
            return [];
        }
        $waiting = $this->reservations->waitingByItem(ItemReference::formPrefix($form->getUuid()), \DateTimeImmutable::createFromInterface($this->clock->now()));

        $usage = [];
        foreach ($form->getSteps() as $step) {
            foreach ($step->getStepFields() as $stepField) {
                $config = $stepField->getField()->getConfig();
                foreach (\is_array($config['options'] ?? null) ? $config['options'] : [] as $option) {
                    if (! \is_array($option) || ! \is_scalar($option['value'] ?? null)) {
                        continue;
                    }
                    $value = (string) $option['value'];
                    $reference = ItemReference::option($form->getUuid(), $step->getUuid(), $stepField->getField()->getName(), $value)->value;
                    if (! isset($places[$reference])) {
                        continue;
                    }
                    $held = min($waiting[$reference] ?? 0, $places[$reference]['taken']);
                    $usage[$stepField->getUuid()][$value] = [
                        'taken' => $places[$reference]['taken'] - $held,
                        'waiting' => $held,
                    ];
                }
            }
        }

        return $usage;
    }
}
