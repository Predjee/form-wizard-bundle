<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Export;

use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceType;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Export\SubmissionExportColumnsInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * Invoice and credit note numbers, only for forms that issued at least one invoice.
 *
 * @internal
 */
final readonly class InvoiceNumberExportColumns implements SubmissionExportColumnsInterface
{
    private const string DOMAIN = 'yiggle_form_wizard';

    public function __construct(
        private InvoiceRepositoryInterface $invoices,
        private TranslatorInterface $translator,
    ) {
    }

    #[\Override]
    public function headers(WizardFormInterface $form): array
    {
        return $this->invoices->existForForm($form->getUuid()) ? $this->columnHeaders() : [];
    }

    #[\Override]
    public function cells(WizardFormInterface $form, array $submissions): array
    {
        if ($submissions === [] || ! $this->invoices->existForForm($form->getUuid())) {
            return [];
        }
        $uuids = array_map(static fn (WizardSubmissionInterface $submission): string => $submission->getUuid(), $submissions);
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
     * @param list<Invoice> $documents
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
