<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;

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

    public function save(WizardStep $step, bool $flush = true): void
    {
        $this->getEntityManager()->persist($step);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
