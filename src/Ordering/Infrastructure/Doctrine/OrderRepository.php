<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\Hive\Ordering\Application\Order\OrdersOfSubmissionsInterface;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<Order>
 */
final class OrderRepository extends ServiceEntityRepository implements OrderRepositoryInterface, OrdersOfSubmissionsInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Order::class);
    }

    #[\Override]
    public function add(OrderInterface $order): void
    {
        $this->getEntityManager()->persist($order);
    }

    #[\Override]
    public function findBySubmission(SubmissionInterface $submission): ?OrderInterface
    {
        return $this->findOneBy([
            'submission' => $submission->getUuid(),
        ]);
    }

    #[\Override]
    public function ordersOf(array $submissionUuids): array
    {
        if ($submissionUuids === []) {
            return [];
        }

        /** @var list<OrderInterface> $orders */
        $orders = $this->createQueryBuilder('o')
            ->addSelect('l')
            ->leftJoin('o.lines', 'l')
            ->andWhere('o.submission IN (:submissions)')
            ->setParameter('submissions', $submissionUuids)
            ->getQuery()
            ->getResult();

        $bySubmission = [];
        foreach ($orders as $order) {
            $bySubmission[$order->getSubmission()->getUuid()] = $order;
        }

        return $bySubmission;
    }

    #[\Override]
    public function countByForm(string $formUuid): int
    {
        return (int) $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->join('o.submission', 's')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
