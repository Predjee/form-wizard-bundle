<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Provider\WizardFormProviderInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * @internal Use {@see WizardFormProviderInterface}.
 */
final readonly class DoctrineWizardFormProvider implements WizardFormProviderInterface
{
    private const int MAX_LIMIT = 1000;

    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    #[\Override]
    public function getForm(string $uuid): ?WizardFormInterface
    {
        return $this->em->find(WizardForm::class, $uuid);
    }

    #[\Override]
    public function getForms(bool $publishedOnly = false): array
    {
        $qb = $this->em->createQueryBuilder()->select('f')->from(WizardForm::class, 'f')->orderBy('f.title', 'ASC');
        if ($publishedOnly) {
            $qb->andWhere('f.published = true');
        }

        /** @var list<WizardFormInterface> */
        return $qb->getQuery()->getResult();
    }

    #[\Override]
    public function getSubmission(string $reference): ?WizardSubmissionInterface
    {
        return $this->em->find(WizardSubmission::class, $reference);
    }

    #[\Override]
    public function getSubmissions(string $formUuid, array $statuses = [], int $limit = 100, int $offset = 0): array
    {
        /** @var list<WizardSubmissionInterface> */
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
            ->from(WizardSubmission::class, 's')
            ->andWhere('IDENTITY(s.form) = :form')
            ->setParameter('form', $formUuid);
        if ($statuses !== []) {
            $qb->andWhere('s.status IN (:statuses)')->setParameter('statuses', array_map(static fn (SubmissionStatus $status): string => $status->value, $statuses));
        }

        return $qb;
    }
}
