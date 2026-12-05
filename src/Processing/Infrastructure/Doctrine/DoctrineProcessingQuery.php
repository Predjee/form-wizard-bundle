<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Processing\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\FormWizardBundle\Mail\Application\MessageHandler\SendStatusMailHandler;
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
    public function findUnconfirmed(array $mailTypes, \DateTimeImmutable $before, int $limit): array
    {
        /** @var list<WizardSubmissionInterface> $items */
        $items = $this->unconfirmed($mailTypes, $before)
            ->orderBy('s.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $items;
    }

    #[\Override]
    public function countUnconfirmed(array $mailTypes, \DateTimeImmutable $before): int
    {
        return (int) $this->unconfirmed($mailTypes, $before)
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
            ->andWhere('n.sentAt IS NOT NULL')
            ->andWhere('n.sentAt >= :since')
            ->setParameter('since', $since)
            ->groupBy('n.type')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            // A mail sent once per occurrence (each refund) counts under its type.
            $type = explode(SendStatusMailHandler::OCCURRENCE_SEPARATOR, $row['type'], 2)[0];
            $counts[$type] = ($counts[$type] ?? 0) + (int) $row['count'];
        }

        return $counts;
    }

    /**
     * @param non-empty-list<string> $mailTypes
     */
    private function unconfirmed(array $mailTypes, \DateTimeImmutable $before): QueryBuilder
    {
        $builder = $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(WizardSubmissionInterface::class, 's')
            ->andWhere('s.status = :completed')
            ->andWhere('s.createdAt < :before')
            ->setParameter('completed', SubmissionStatus::Completed->value)
            ->setParameter('before', $before);

        $missing = [];
        foreach ($mailTypes as $index => $mailType) {
            $missing[] = \sprintf(
                'NOT EXISTS (SELECT n%1$d.id FROM %2$s n%1$d WHERE n%1$d.submission = s AND n%1$d.type = :type%1$d'
                . ' AND (n%1$d.sentAt IS NOT NULL OR n%1$d.claimedAt >= :before))',
                $index,
                SentMail::class,
            );
            $builder->setParameter('type' . $index, $mailType);
        }

        return $builder->andWhere($builder->expr()->orX(...$missing));
    }
}
