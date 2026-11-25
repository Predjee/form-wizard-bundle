<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * Default entity; hosts that need own columns configure a subclass of {@see BaseWizardSubmission} instead.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'fw_submission')]
class WizardSubmission extends BaseWizardSubmission
{
}
