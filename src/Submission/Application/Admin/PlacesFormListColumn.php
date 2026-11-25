<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Admin;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormListColumnInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;

/**
 * @internal "12 of 50 places taken" for forms with a maximum, the number of registrations otherwise.
 */
final readonly class PlacesFormListColumn implements WizardFormListColumnInterface
{
    public function __construct(
        private CapacityService $capacity,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function columns(WizardFormInterface $form): array
    {
        $places = $this->capacity->places($form);

        return [
            'places' => $places['max'] === null
                ? (string) $places['taken']
                : $this->translator->trans('yiggle_form_wizard.form.places_taken', [
                    '{taken}' => $places['taken'],
                    '{max}' => $places['max'],
                ], 'admin'),
        ];
    }
}
