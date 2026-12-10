<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Export;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Submission\Application\Export\SubmissionExportColumnsInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * Invoice and credit note numbers, only for forms that issued at least one invoice.
 *
 * @internal
 */
final readonly class InvoiceNumberExportColumns implements SubmissionExportColumnsInterface
{
    private const string DOMAIN = 'yiggle_hive';

    public function __construct(
        private InvoiceRepositoryInterface $invoices,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function headers(FormInterface $form): array
    {
        return $this->invoices->existForForm($form->getUuid()) ? $this->columnHeaders() : [];
    }

    #[\Override]
    public function cells(FormInterface $form, array $submissions): array
    {
        if ($submissions === [] || ! $this->invoices->existForForm($form->getUuid())) {
            return [];
        }
        $uuids = array_map(static fn (SubmissionInterface $submission): string => $submission->getUuid(), $submissions);
        $invoices = $this->invoices->forSubmissions($uuids);
        [$invoiceHeader, $creditNoteHeader] = $this->columnHeaders();

        $cells = [];
        foreach ($uuids as $uuid) {
            $documents = $invoices[$uuid] ?? [];
            $cells[$uuid] = [
                $invoiceHeader => self::numbers($documents, InvoiceType::Invoice),
                $creditNoteHeader => self::numbers($documents, InvoiceType::CreditNote),
            ];
        }

        return $cells;
    }

    /**
     * @param list<InvoiceInterface> $documents
     */
    private static function numbers(array $documents, InvoiceType $type): string
    {
        $numbers = [];
        foreach ($documents as $document) {
            if ($document->getType() === $type) {
                $numbers[] = $document->getNumber();
            }
        }

        return implode(', ', $numbers);
    }

    /**
     * @return array{string, string}
     */
    private function columnHeaders(): array
    {
        return [
            $this->translator->trans(self::DOMAIN . '.commerce.csv.invoice_number', [], self::DOMAIN),
            $this->translator->trans(self::DOMAIN . '.commerce.csv.credit_note_number', [], self::DOMAIN),
        ];
    }
}
