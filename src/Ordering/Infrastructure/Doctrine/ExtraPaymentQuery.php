<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\Hive\Ordering\Application\ExtraPayment\ExtraPaymentsInterface;
use Yiggle\Hive\Ordering\Domain\Model\Order;
use Yiggle\Hive\Ordering\Domain\Model\Refund;
use Yiggle\Hive\Ordering\Domain\Model\RefundStatus;
use Yiggle\Hive\Payment\Domain\Model\PaymentStatus;
use Yiggle\Hive\Payment\Domain\Model\SubmissionPayment;

/**
 * @internal
 */
final readonly class ExtraPaymentQuery implements ExtraPaymentsInterface
{
    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    #[\Override]
    public function ofSubmissions(array $submissionUuids): array
    {
        if ($submissionUuids === []) {
            return [];
        }

        /** @var list<SubmissionPayment> $payments */
        $payments = $this->extraPayments()
            ->andWhere('o.submission IN (:submissions)')
            ->setParameter('submissions', $submissionUuids)
            ->orderBy('p.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        $bySubmission = [];
        foreach ($payments as $payment) {
            $bySubmission[$payment->getSubmission()->getUuid()][] = $payment;
        }

        return $bySubmission;
    }

    #[\Override]
    public function submissionsOf(string $formUuid): array
    {
        $rows = $this->extraPayments()
            ->select('DISTINCT IDENTITY(o.submission) AS submission')
            ->join('o.submission', 's')
            ->andWhere('IDENTITY(s.form) = :formUuid')
            ->setParameter('formUuid', $formUuid)
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'submission');
    }

    private function extraPayments(): QueryBuilder
    {
        $sentBack = $this->em->createQueryBuilder()
            ->select('r.id')
            ->from(Refund::class, 'r')
            ->where('r.payment = p')
            ->andWhere('r.status <> :failed');

        return $this->em->createQueryBuilder()
            ->select('p')
            ->from(SubmissionPayment::class, 'p')
            ->join(Order::class, 'o', 'WITH', 'o.submission = p.submission')
            ->where('p.status = :completed')
            ->andWhere('o.paidByPaymentId IS NULL OR o.paidByPaymentId <> p.id')
            ->andWhere('NOT EXISTS (' . $sentBack->getDQL() . ')')
            ->setParameter('completed', PaymentStatus::Completed->value)
            ->setParameter('failed', RefundStatus::Failed->value);
    }
}
