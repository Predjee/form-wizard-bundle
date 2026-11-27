<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\FormWizardBundle\Form\Domain\Model\BaseWizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardStep;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;

/**
 * Default repository of the configured form model (`yiggle_form_wizard.objects.form`).
 *
 * @extends ServiceEntityRepository<BaseWizardForm>
 *
 * Extend it for own queries (`objects.*.repository`); inject the repository interface, not this class.
 *
 * @api
 */
class WizardFormRepository extends ServiceEntityRepository implements WizardFormRepositoryInterface
{
    /**
     * @param class-string<BaseWizardForm> $entityClass
     */
    public function __construct(
        ManagerRegistry $registry,
        #[Autowire(param: 'yiggle_form_wizard.model.form.class')]
        string $entityClass,
    ) {
        parent::__construct($registry, $entityClass);
    }

    #[\Override]
    public function findByUuid(string $uuid): ?WizardFormInterface
    {
        return $this->findOneBy([
            'uuid' => $uuid,
            'trashedAt' => null,
        ]);
    }

    #[\Override]
    public function findTrashedByUuid(string $uuid): ?WizardFormInterface
    {
        $form = $this->find($uuid);

        return $form?->isTrashed() === true ? $form : null;
    }

    /**
     * @param list<string> $uuids
     * @return list<WizardFormInterface>
     */
    #[\Override]
    public function findByUuids(array $uuids): array
    {
        return $uuids === [] ? [] : array_values($this->findBy([
            'uuid' => $uuids,
            'trashedAt' => null,
        ]));
    }

    /**
     * @return list<WizardFormInterface>
     */
    #[\Override]
    public function findAll(): array
    {
        return array_values($this->findBy([
            'trashedAt' => null,
        ]));
    }

    /**
     * @return list<WizardFormInterface>
     */
    #[\Override]
    public function findAllIncludingTrashed(): array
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

        /** @var WizardFormInterface|null $form */
        $form = $qb
            ->select('f', 's', 'sf', 'field')
            ->from($this->getEntityName(), 'f')
            ->leftJoin('f.steps', 's')
            ->leftJoin('s.stepFields', 'sf')
            ->leftJoin('sf.field', 'field')
            ->where('f.uuid = :uuid')
            ->andWhere('f.trashedAt IS NULL')
            ->setParameter('uuid', $uuid)
            ->getQuery()
            ->getOneOrNullResult();

        return $form;
    }

    private function entity(WizardFormInterface $wizardForm): BaseWizardForm
    {
        if (! $wizardForm instanceof BaseWizardForm) {
            throw new \InvalidArgumentException(sprintf('Expected a subclass of %s, got %s.', BaseWizardForm::class, $wizardForm::class));
        }

        return $wizardForm;
    }
}
