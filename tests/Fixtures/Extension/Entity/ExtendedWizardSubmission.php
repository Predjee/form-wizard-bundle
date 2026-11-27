<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Entity;

use Doctrine\ORM\Mapping as ORM;
use Yiggle\FormWizardBundle\Submission\Domain\Model\BaseWizardSubmission;

/**
 * A host submission entity with one extra column, as documented in docs/developer/extending/own-data.md.
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_submission')]
class ExtendedWizardSubmission extends BaseWizardSubmission
{
    #[ORM\Column(name: 'external_reference', length: 64, nullable: true)]
    private ?string $externalReference = null;

    public function getExternalReference(): ?string
    {
        return $this->externalReference;
    }

    public function setExternalReference(?string $externalReference): void
    {
        $this->externalReference = $externalReference;
    }
}
