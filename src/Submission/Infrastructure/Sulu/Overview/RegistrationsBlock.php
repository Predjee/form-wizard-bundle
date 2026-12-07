<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Overview;

use Yiggle\Hive\Form\Application\Admin\Overview\FormOverviewBlockInterface;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Submission\Application\Capacity\CapacityService;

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
