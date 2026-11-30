<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\FormWizardBundle\Form\Application\Admin\StepFieldRemoverInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;

/**
 * @internal
 */
final readonly class DoctrineStepFieldRemover implements StepFieldRemoverInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function remove(WizardStepField $stepField): void
    {
        $this->entityManager->remove($stepField);
    }
}
