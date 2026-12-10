<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Yiggle\Hive\Form\Domain\Model\BaseForm;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;

/**
 * Default repository of the configured form model (`yiggle_hive.objects.form`).
 *
 * @extends ServiceEntityRepository<BaseForm>
 *
 * Extend it for own queries (`objects.*.repository`); inject the repository interface, not this class.
 *
 * @api
 */
class FormRepository extends ServiceEntityRepository implements FormRepositoryInterface
{
    /**
     * @param class-string<BaseForm> $entityClass
     */
    public function __construct(
        ManagerRegistry $registry,
        #[Autowire(param: 'yiggle_hive.model.form.class')]
        string $entityClass,
    ) {
        parent::__construct($registry, $entityClass);
    }

    #[\Override]
    public function findByUuid(string $uuid): ?FormInterface
    {
        return $this->findOneBy([
            'uuid' => $uuid,
            'trashedAt' => null,
        ]);
    }

    #[\Override]
    public function findTrashedByUuid(string $uuid): ?FormInterface
    {
        $form = $this->find($uuid);

        return $form?->isTrashed() === true ? $form : null;
    }

    /**
     * @param list<string> $uuids
     * @return list<FormInterface>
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
     * @return list<FormInterface>
     */
    #[\Override]
    public function findAll(): array
    {
        return array_values($this->findBy([
            'trashedAt' => null,
        ]));
    }

    /**
     * @return list<FormInterface>
     */
    #[\Override]
    public function findAllIncludingTrashed(): array
    {
        return array_values(parent::findAll());
    }

    #[\Override]
    public function add(FormInterface $wizardForm): void
    {
        $this->getEntityManager()->persist($this->entity($wizardForm));
    }

    #[\Override]
    public function save(FormInterface $wizardForm): void
    {
        $this->getEntityManager()->persist($this->entity($wizardForm));
        $this->getEntityManager()->flush();
    }

    #[\Override]
    public function remove(FormInterface $wizardForm): void
    {
        $this->getEntityManager()->remove($this->entity($wizardForm));
    }

    #[\Override]
    public function isStepIdInUse(string $stepUuid): bool
    {
        return $this->getEntityManager()->find(Step::class, $stepUuid) !== null;
    }

    #[\Override]
    public function findWithStructure(string $uuid): ?FormInterface
    {
        $qb = $this->getEntityManager()->createQueryBuilder();

        /** @var FormInterface|null $form */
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

    private function entity(FormInterface $wizardForm): BaseForm
    {
        if (! $wizardForm instanceof BaseForm) {
            throw new \InvalidArgumentException(sprintf('Expected a subclass of %s, got %s.', BaseForm::class, $wizardForm::class));
        }

        return $wizardForm;
    }
}
