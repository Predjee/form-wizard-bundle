<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Mail;

use Yiggle\FormWizardBundle\Commerce\Application\Invoice\InvoiceLinkGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceType;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Mail\Application\Port\MailContextProviderInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

/**
 * The signed link to the order's invoice in the confirmation mail (`invoiceUrl`), and to the latest credit note in
 * the refund mail (`creditNoteUrl`). The other status mails go out before payment, so they have neither.
 *
 * @internal
 */
final readonly class InvoiceMailContextProvider implements MailContextProviderInterface
{
    public function __construct(
        private OrderRepositoryInterface $orders,
        private InvoiceRepositoryInterface $invoices,
        private InvoiceLinkGeneratorInterface $links,
    ) {
    }

    #[\Override]
    public function context(WizardFormInterface $form, WizardSubmissionInterface $submission, bool $statusMail): array
    {
        $order = $this->orders->findBySubmission($submission);
        if ($order === null) {
            return [
                'invoiceUrl' => null,
                'creditNoteUrl' => null,
            ];
        }
        $invoice = $statusMail ? null : $this->invoices->findByIssueKey($order, Invoice::INVOICE_KEY);
        $creditNotes = $statusMail
            ? array_filter($this->invoices->forOrder($order), static fn (Invoice $document): bool => $document->getType() === InvoiceType::CreditNote)
            : [];
        $creditNote = $creditNotes === [] ? null : end($creditNotes);

        return [
            'invoiceUrl' => $invoice?->getType() === InvoiceType::Invoice ? $this->links->generate($invoice) : null,
            'creditNoteUrl' => $creditNote === null ? null : $this->links->generate($creditNote),
        ];
    }

    #[\Override]
    public function variables(WizardFormInterface $form, WizardSubmissionInterface $submission): array
    {
        return [];
    }
}
