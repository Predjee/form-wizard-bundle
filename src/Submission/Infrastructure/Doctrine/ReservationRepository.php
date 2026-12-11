<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\Hive\Submission\Domain\Model\ItemReference;
use Yiggle\Hive\Submission\Domain\Model\Reservation;
use Yiggle\Hive\Submission\Domain\Model\ReservationState;
use Yiggle\Hive\Submission\Domain\Repository\ReservationRepositoryInterface;

/**
 * @internal
 */
final readonly class ReservationRepository implements ReservationRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    #[\Override]
    public function find(string $submissionUuid, ItemReference $item): ?Reservation
    {
        return $this->em->getRepository(Reservation::class)->findOneBy([
            'submission' => $submissionUuid,
            'itemReference' => $item->value,
        ]);
    }

    #[\Override]
    public function forSubmission(string $submissionUuid, string $itemPrefix = ''): array
    {
        return $this->withPrefix(
            $this->em->createQueryBuilder()
                ->select('r')
                ->from(Reservation::class, 'r')
                ->andWhere('r.submission = :submission')
                ->setParameter('submission', $submissionUuid)
                ->orderBy('r.itemReference', 'ASC'),
            $itemPrefix,
        )->getQuery()->getResult();
    }

    #[\Override]
    public function save(Reservation ...$reservations): void
    {
        foreach ($reservations as $reservation) {
            $this->em->persist($reservation);
        }
        $this->em->flush();
    }

    #[\Override]
    public function waitingByItem(string $itemPrefix, \DateTimeImmutable $now): array
    {
        $rows = $this->withPrefix(
            $this->em->createQueryBuilder()
                ->select('r.itemReference AS item', 'SUM(r.quantity) AS quantity')
                ->from(Reservation::class, 'r')
                ->andWhere('r.state = :held')
                ->andWhere('r.expiresAt > :now')
                ->setParameter('held', ReservationState::Held->value)
                ->setParameter('now', $now)
                ->groupBy('r.itemReference'),
            $itemPrefix,
        )->getQuery()->getArrayResult();

        $waiting = [];
        foreach ($rows as $row) {
            $waiting[(string) $row['item']] = (int) $row['quantity'];
        }

        return $waiting;
    }

    #[\Override]
    public function overLimitBySubmission(array $submissionUuids): array
    {
        if ($submissionUuids === []) {
            return [];
        }

        $rows = $this->em->createQueryBuilder()
            ->select('IDENTITY(r.submission) AS submission', 'MAX(r.overLimit) AS overLimit')
            ->from(Reservation::class, 'r')
            ->andWhere('r.submission IN (:submissions)')
            ->andWhere('r.state = :confirmed')
            ->andWhere('r.overLimit > 0')
            ->setParameter('submissions', $submissionUuids)
            ->setParameter('confirmed', ReservationState::Confirmed->value)
            ->groupBy('r.submission')
            ->getQuery()
            ->getArrayResult();

        $overLimit = [];
        foreach ($rows as $row) {
            $overLimit[(string) $row['submission']] = (int) $row['overLimit'];
        }

        return $overLimit;
    }

    private function withPrefix(QueryBuilder $qb, string $prefix): QueryBuilder
    {
        if ($prefix === '') {
            return $qb;
        }

        return $qb->andWhere('SUBSTRING(r.itemReference, 1, :prefixLength) = :prefix')
            ->setParameter('prefixLength', mb_strlen($prefix))
            ->setParameter('prefix', $prefix);
    }
}
