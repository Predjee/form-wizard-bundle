<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension;

use Yiggle\FormWizardBundle\Form\Application\Admin\WizardFormAdminSectionInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity\ExtendedWizardForm;

/**
 * Exposes the extra form column to the form admin API, as documented in docs/developer/extending/own-data.md.
 */
final readonly class CostCenterAdminSection implements WizardFormAdminSectionInterface
{
    #[\Override]
    public function read(WizardFormInterface $form): array
    {
        return [
            'costCenter' => $form instanceof ExtendedWizardForm ? $form->getCostCenter() : null,
        ];
    }

    #[\Override]
    public function write(WizardFormInterface $form, array $payload): void
    {
        if (! $form instanceof ExtendedWizardForm || ! \array_key_exists('costCenter', $payload)) {
            return;
        }

        $costCenter = $payload['costCenter'];
        $form->setCostCenter(\is_string($costCenter) && $costCenter !== '' ? $costCenter : null);
    }
}
