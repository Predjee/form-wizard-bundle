<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Form\Domain\Model\BaseWizardForm;

/**
 * A host form entity with one extra column, as documented in docs/developer/extending/own-data.md.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_forms')]
class ExtendedWizardForm extends BaseWizardForm
{
    #[ORM\Column(name: 'cost_center', length: 32, nullable: true)]
    private ?string $costCenter = null;

    public function getCostCenter(): ?string
    {
        return $this->costCenter;
    }

    public function setCostCenter(?string $costCenter): void
    {
        $this->costCenter = $costCenter;
    }
}
