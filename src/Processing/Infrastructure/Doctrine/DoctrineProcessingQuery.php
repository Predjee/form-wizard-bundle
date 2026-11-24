<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\FormWizardBundle\Mail\Domain\Model\SentMail;
use Yiggle\FormWizardBundle\Processing\Application\Query\ProcessingQueryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal
 */
final readonly class DoctrineProcessingQuery implements ProcessingQueryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[\Override]
    public function findUnconfirmed(string $mailType, \DateTimeImmutable $createdBefore, int $limit): array
    {
        /** @var list<WizardSubmissionInterface> $items */
        $items = $this->unconfirmed($mailType, $createdBefore)
            ->orderBy('s.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $items;
    }

    #[\Override]
    public function countUnconfirmed(string $mailType, \DateTimeImmutable $createdBefore): int
    {
        return (int) $this->unconfirmed($mailType, $createdBefore)
            ->select('COUNT(s.uuid)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    #[\Override]
    public function countsByStatusSince(\DateTimeImmutable $since): array
    {
        /** @var list<array{status: SubmissionStatus|string, count: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('s.status AS status', 'COUNT(s.uuid) AS count')
            ->from(WizardSubmissionInterface::class, 's')
            ->andWhere('s.createdAt >= :since')
            ->setParameter('since', $since)
            ->groupBy('s.status')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $status = $row['status'] instanceof SubmissionStatus ? $row['status']->value : $row['status'];
            $counts[$status] = (int) $row['count'];
        }

        return $counts;
    }

    #[\Override]
    public function sentMailCountsSince(\DateTimeImmutable $since): array
    {
        /** @var list<array{type: string, count: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('n.type AS type', 'COUNT(n.id) AS count')
            ->from(SentMail::class, 'n')
            ->andWhere('n.sentAt >= :since')
            ->setParameter('since', $since)
            ->groupBy('n.type')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['type']] = (int) $row['count'];
        }

        return $counts;
    }

    private function unconfirmed(string $mailType, \DateTimeImmutable $createdBefore): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(WizardSubmissionInterface::class, 's')
            ->andWhere('s.status = :completed')
            ->andWhere('s.createdAt < :before')
            ->andWhere(\sprintf('NOT EXISTS (SELECT n.id FROM %s n WHERE n.submission = s AND n.type = :type)', SentMail::class))
            ->setParameter('completed', SubmissionStatus::Completed->value)
            ->setParameter('before', $createdBefore)
            ->setParameter('type', $mailType);
    }
}
