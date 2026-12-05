<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Search;

use CmsIg\Seal\Reindex\ReindexConfig;
use CmsIg\Seal\Reindex\ReindexProviderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * Feeds invoice and credit note numbers into Sulu's admin search; a hit opens the submission in its form's inbox.
 * Invoices whose submission was deleted are left out, so a reindex removes their document.
 *
 * @internal
 */
final readonly class AdminInvoiceReindexProvider implements ReindexProviderInterface
{
    public const string INDEX = 'admin';

    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public static function identifier(string $invoiceId): string
    {
        return CommerceAdminKeys::RESOURCE_KEY_INVOICES . '__' . $invoiceId;
    }

    #[\Override]
    public static function getIndex(): string
    {
        return self::INDEX;
    }

    #[\Override]
    public function total(): ?int
    {
        $count = $this->linkedInvoices()->select('COUNT(invoice.id)')->getQuery()->getSingleScalarResult();

        return is_numeric($count) ? (int) $count : null;
    }

    #[\Override]
    public function provide(ReindexConfig $reindexConfig): \Generator
    {
        $query = $this->linkedInvoices()->select(
            'invoice.id',
            'invoice.number',
            'invoice.issuedAt',
            'IDENTITY(o.submission) AS submissionUuid',
            'IDENTITY(submission.form) AS formUuid',
        );

        $identifiers = $reindexConfig->getIdentifiers();
        if ($identifiers !== []) {
            $ids = $this->invoiceIds($identifiers);
            if ($ids === []) {
                return;
            }

            $query->andWhere('invoice.id IN (:ids)')->setParameter('ids', $ids);
        }

        /** @var iterable<array{id: string, number: string, issuedAt: \DateTimeImmutable, submissionUuid: string, formUuid: string}> $rows */
        $rows = $query->getQuery()->toIterable();
        foreach ($rows as $row) {
            yield [
                'id' => self::identifier($row['id']),
                'resourceKey' => CommerceAdminKeys::RESOURCE_KEY_INVOICES,
                'resourceId' => $row['id'],
                'title' => $row['number'],
                'securityContext' => SubmissionAdminKeys::SECURITY_CONTEXT,
                'createdAt' => $row['issuedAt']->format('c'),
                'metadata' => [
                    'formId' => $row['formUuid'],
                    'submissionId' => $row['submissionUuid'],
                ],
            ];
        }
    }

    private function linkedInvoices(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->from(Invoice::class, 'invoice')
            ->join('invoice.order', 'o')
            ->join('o.submission', 'submission');
    }

    /**
     * @param string[] $identifiers
     * @return list<string>
     */
    private function invoiceIds(array $identifiers): array
    {
        $prefix = self::identifier('');
        $ids = [];
        foreach ($identifiers as $identifier) {
            if (str_starts_with($identifier, $prefix)) {
                $ids[] = substr($identifier, \strlen($prefix));
            }
        }

        return $ids;
    }
}
