<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Mail\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\SentMailQueryInterface;
use Yiggle\FormWizardBundle\Mail\Domain\Model\SentMail;

/**
 * @internal
 */
final readonly class DoctrineSentMailQuery implements SentMailQueryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[\Override]
    public function sentFor(string $submissionUuid): array
    {
        /** @var list<array{type: string, sentAt: \DateTimeImmutable}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('n.type AS type', 'n.sentAt AS sentAt')
            ->from(SentMail::class, 'n')
            ->andWhere('n.submission = :uuid')
            ->andWhere('n.sentAt IS NOT NULL')
            ->setParameter('uuid', $submissionUuid)
            ->orderBy('n.sentAt', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_column($rows, 'sentAt', 'type');
    }

    #[\Override]
    public function sentAt(array $submissionUuids, string $type): array
    {
        if ($submissionUuids === []) {
            return [];
        }

        /** @var list<array{uuid: string, sentAt: \DateTimeImmutable}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(n.submission) AS uuid', 'n.sentAt AS sentAt')
            ->from(SentMail::class, 'n')
            ->andWhere('n.submission IN (:uuids)')
            ->andWhere('n.type = :type')
            ->andWhere('n.sentAt IS NOT NULL')
            ->setParameter('uuids', $submissionUuids)
            ->setParameter('type', $type)
            ->getQuery()
            ->getArrayResult();

        $sent = [];
        foreach ($rows as $row) {
            $sent[$row['uuid']] = $row['sentAt'];
        }

        return $sent;
    }
}
