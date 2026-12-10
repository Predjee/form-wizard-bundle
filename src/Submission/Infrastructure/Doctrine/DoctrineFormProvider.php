<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Submission\Application\Provider\FormProviderInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * @internal Use {@see FormProviderInterface}.
 */
final readonly class DoctrineFormProvider implements FormProviderInterface
{
    private const int MAX_LIMIT = 1000;

    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    #[\Override]
    public function getForm(string $uuid): ?FormInterface
    {
        return $this->em->find(FormInterface::class, $uuid);
    }

    #[\Override]
    public function getForms(bool $publishedOnly = false): array
    {
        $qb = $this->em->createQueryBuilder()->select('f')->from(FormInterface::class, 'f')->orderBy('f.title', 'ASC');
        if ($publishedOnly) {
            $qb->andWhere('f.published = true');
        }

        /** @var list<FormInterface> */
        return $qb->getQuery()->getResult();
    }

    #[\Override]
    public function getSubmission(string $reference): ?SubmissionInterface
    {
        return $this->em->find(SubmissionInterface::class, $reference);
    }

    #[\Override]
    public function getSubmissions(string $formUuid, array $statuses = [], int $limit = 100, int $offset = 0): array
    {
        /** @var list<SubmissionInterface> */
        return $this->submissions($formUuid, $statuses)
            ->select('s')
            ->orderBy('s.createdAt', 'DESC')
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(min(self::MAX_LIMIT, max(1, $limit)))
            ->getQuery()
            ->getResult();
    }

    #[\Override]
    public function countSubmissions(string $formUuid, array $statuses = []): int
    {
        return (int) $this->submissions($formUuid, $statuses)->select('COUNT(s.uuid)')->getQuery()->getSingleScalarResult();
    }

    /**
     * @param list<SubmissionStatus> $statuses
     */
    private function submissions(string $formUuid, array $statuses): QueryBuilder
    {
        $qb = $this->em->createQueryBuilder()
            ->from(SubmissionInterface::class, 's')
            ->andWhere('IDENTITY(s.form) = :form')
            ->setParameter('form', $formUuid);
        if ($statuses !== []) {
            $qb->andWhere('s.status IN (:statuses)')->setParameter('statuses', array_map(static fn (SubmissionStatus $status): string => $status->value, $statuses));
        }

        return $qb;
    }
}
