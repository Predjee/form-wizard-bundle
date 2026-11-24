<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardField;

/**
 * @internal
 * @extends ServiceEntityRepository<WizardField>
 */
final class WizardFieldRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WizardField::class);
    }

    public function save(WizardField $field, bool $flush = true): void
    {
        $this->getEntityManager()->persist($field);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
