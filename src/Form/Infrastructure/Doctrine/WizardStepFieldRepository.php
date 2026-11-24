<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStepField;

/**
 * @internal
 * @extends ServiceEntityRepository<WizardStepField>
 */
final class WizardStepFieldRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WizardStepField::class);
    }

    #[\Override]
    public function find(mixed $id, \Doctrine\DBAL\LockMode|int|null $lockMode = null, int|null $lockVersion = null): ?WizardStepField
    {
        /** @var WizardStepField|null $entity */
        $entity = parent::find($id, $lockMode, $lockVersion);

        return $entity;
    }

    public function save(WizardStepField $field): void
    {
        $this->getEntityManager()->persist($field);
        $this->getEntityManager()->flush();
    }
}
