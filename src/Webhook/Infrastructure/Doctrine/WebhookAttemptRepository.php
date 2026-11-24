<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Webhook\Infrastructure\Doctrine;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Yiggle\FormWizardBundle\Webhook\Domain\Model\WebhookAttempt;
use Yiggle\FormWizardBundle\Webhook\Domain\Repository\WebhookAttemptRepositoryInterface;

/**
 * @internal
 *
 * @extends ServiceEntityRepository<WebhookAttempt>
 */
final class WebhookAttemptRepository extends ServiceEntityRepository implements WebhookAttemptRepositoryInterface
{
    public const int KEEP = 20;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WebhookAttempt::class);
    }

    /**
     * Stores the attempt and forgets all but the most recent ones of its webhook.
     */
    public function record(WebhookAttempt $attempt): void
    {
        $em = $this->getEntityManager();
        $em->persist($attempt);
        $em->flush();

        /** @var list<int> $keep */
        $keep = array_column($this->createQueryBuilder('a')
            ->select('a.id')
            ->andWhere('a.webhookId = :webhook')
            ->setParameter('webhook', $attempt->getWebhookId())
            ->orderBy('a.id', 'DESC')
            ->setMaxResults(self::KEEP)
            ->getQuery()
            ->getArrayResult(), 'id');

        $em->createQueryBuilder()
            ->delete(WebhookAttempt::class, 'a')
            ->andWhere('a.webhookId = :webhook')
            ->andWhere('a.id NOT IN (:keep)')
            ->setParameter('webhook', $attempt->getWebhookId())
            ->setParameter('keep', $keep)
            ->getQuery()
            ->execute();
    }

    /**
     * @return list<WebhookAttempt>
     */
    public function latestForForm(string $formUuid): array
    {
        /** @var list<WebhookAttempt> */
        return $this->createQueryBuilder('a')
            ->andWhere('a.formUuid = :form')
            ->setParameter('form', $formUuid)
            ->orderBy('a.id', 'DESC')
            ->setMaxResults(self::KEEP * 5)
            ->getQuery()
            ->getResult();
    }
}
