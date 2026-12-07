<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension;

use Yiggle\FormWizardBundle\Form\Application\Kind\AsFormKind;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindInterface;
use Yiggle\FormWizardBundle\Form\Application\Kind\FormKindNavigation;
use Yiggle\FormWizardBundle\Form\Application\Kind\RequiredStep;

/**
 * A second form kind built on `@api` types only, as a host or the shop bridge would (FW-992).
 */
#[AsFormKind(self::KEY)]
final class WorkshopFormKind implements FormKindInterface
{
    public const string KEY = 'workshop';

    public const string REQUIRED_STEP = 'participant';

    #[\Override]
    public function label(): string
    {
        return 'app.form_kind.workshop';
    }

    #[\Override]
    public function fieldTypes(): array
    {
        return ['text', 'email', 'choice_with_price'];
    }

    #[\Override]
    public function requiredSteps(): array
    {
        return [new RequiredStep(self::REQUIRED_STEP, 'Participant')];
    }

    #[\Override]
    public function navigation(): FormKindNavigation
    {
        return new FormKindNavigation('app.form_kind.workshop', 'su-calendar');
    }
}
