<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Doctrine;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundInterface;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Ordering\Domain\Repository\RefundRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 */
final readonly class RefundRepository implements RefundRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    #[\Override]
    public function forOrder(OrderInterface $order): array
    {
        /** @var list<RefundInterface> $refunds */
        $refunds = $this->em->createQueryBuilder()
            ->select('refund')
            ->from(Refund::class, 'refund')
            ->where('refund.order = :order')
            ->setParameter('order', $order->getId())
            ->orderBy('refund.sequence', 'ASC')
            ->getQuery()
            // Another request may have changed a refund this entity manager already holds.
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        return $refunds;
    }

    #[\Override]
    public function hasRefunded(SubmissionInterface $submission): bool
    {
        $found = $this->em->createQueryBuilder()
            ->select('refund.id')
            ->from(Refund::class, 'refund')
            ->join('refund.order', 'o')
            ->where('o.submission = :submission')
            ->andWhere('refund.status = :refunded')
            ->setParameter('submission', $submission->getUuid())
            ->setParameter('refunded', RefundStatus::Refunded->value)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $found !== null;
    }

    #[\Override]
    public function reserve(OrderInterface $order, string $idempotencyKey, \Closure $create): RefundInterface
    {
        return $this->em->wrapInTransaction(function () use ($order, $idempotencyKey, $create): RefundInterface {
            // The order row lock makes a second request wait until the first has stored its refund.
            $this->em->lock($order, LockMode::PESSIMISTIC_WRITE);
            $earlier = $this->forOrder($order);
            foreach ($earlier as $refund) {
                if ($refund->getIdempotencyKey() === $idempotencyKey) {
                    return $refund;
                }
            }

            $refund = $create($earlier);
            $this->em->persist($refund);
            $this->em->flush();

            return $refund;
        });
    }

    #[\Override]
    public function save(RefundInterface $refund): void
    {
        $this->em->persist($refund);
        $this->em->flush();
    }
}
