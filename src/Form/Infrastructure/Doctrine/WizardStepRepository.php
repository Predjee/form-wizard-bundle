<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepInterface;

/**
 * @internal
 * @extends ServiceEntityRepository<WizardStep>
 */
final class WizardStepRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WizardStep::class);
    }

    public function save(WizardStepInterface $step, bool $flush = true): void
    {
        if (! $step instanceof WizardStep) {
            throw new \InvalidArgumentException('Invalid entity: expected ' . WizardStep::class);
        }

        $this->getEntityManager()->persist($step);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
