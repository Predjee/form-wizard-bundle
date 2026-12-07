<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * Default entity; hosts that need own columns configure a subclass of {@see BaseWizardForm} instead.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'hive_forms')]
class WizardForm extends BaseWizardForm
{
}
