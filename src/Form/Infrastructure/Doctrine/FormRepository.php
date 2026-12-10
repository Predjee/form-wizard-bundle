<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Model\Step;
use Yiggle\Hive\Form\Domain\Repository\FormRepositoryInterface;

/**
 * @extends ServiceEntityRepository<Form>
 *
 * @internal
 */
final class FormRepository extends ServiceEntityRepository implements FormRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Form::class);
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

    private function entity(FormInterface $wizardForm): Form
    {
        if (! $wizardForm instanceof Form) {
            throw new \InvalidArgumentException(sprintf('Expected a %s, got %s.', Form::class, $wizardForm::class));
        }

        return $wizardForm;
    }
}
