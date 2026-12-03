<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Overview;

use Yiggle\FormWizardBundle\Form\Application\Admin\Overview\FormOverviewBlockInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Capacity\CapacityService;

/**
 * Places taken against the maximum: counts only, so the form view permission is enough.
 *
 * @internal
 */
final readonly class RegistrationsBlock implements FormOverviewBlockInterface
{
    public function __construct(
        private CapacityService $capacity,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return 'registrations';
    }

    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return $this->capacity->places($form);
    }
}
