<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * @internal
 * @extends ServiceEntityRepository<WizardForm>
 */
final class WizardFormRepository extends ServiceEntityRepository implements WizardFormRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WizardForm::class);
    }

    #[\Override]
    public function findByUuid(string $uuid): ?WizardFormInterface
    {
        return $this->find($uuid);
    }

    /**
     * @param list<string> $uuids
     * @return list<WizardForm>
     */
    #[\Override]
    public function findByUuids(array $uuids): array
    {
        return $uuids === [] ? [] : array_values($this->findBy([
            'uuid' => $uuids,
        ]));
    }

    /**
     * @return list<WizardForm>
     */
    #[\Override]
    public function findAll(): array
    {
        return array_values(parent::findAll());
    }

    #[\Override]
    public function add(WizardFormInterface $wizardForm): void
    {
        $this->getEntityManager()->persist($this->entity($wizardForm));
    }

    #[\Override]
    public function save(WizardFormInterface $wizardForm): void
    {
        $this->getEntityManager()->persist($this->entity($wizardForm));
        $this->getEntityManager()->flush();
    }

    #[\Override]
    public function remove(WizardFormInterface $wizardForm): void
    {
        $this->getEntityManager()->remove($this->entity($wizardForm));
        $this->getEntityManager()->flush();
    }

    #[\Override]
    public function isStepIdInUse(string $stepUuid): bool
    {
        return $this->getEntityManager()->find(WizardStep::class, $stepUuid) !== null;
    }

    #[\Override]
    public function findWithStructure(string $uuid): ?WizardFormInterface
    {
        $qb = $this->getEntityManager()->createQueryBuilder();

        /** @var WizardForm|null $form */
        $form = $qb
            ->select('f', 's', 'sf', 'field')
            ->from(WizardForm::class, 'f')
            ->leftJoin('f.steps', 's')
            ->leftJoin('s.stepFields', 'sf')
            ->leftJoin('sf.field', 'field')
            ->where('f.uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->getQuery()
            ->getOneOrNullResult();

        return $form;
    }

    private function entity(WizardFormInterface $wizardForm): WizardForm
    {
        if (! $wizardForm instanceof WizardForm) {
            throw new \InvalidArgumentException(sprintf('Expected %s, got %s.', WizardForm::class, $wizardForm::class));
        }

        return $wizardForm;
    }
}
