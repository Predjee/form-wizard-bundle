<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Mail;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Notification\Application\Mail\Port\MailContextProviderInterface;
use Yiggle\Hive\Ordering\Application\Invoice\InvoiceLinkGeneratorInterface;
use Yiggle\Hive\Ordering\Domain\Model\Invoice;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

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
    public function context(FormInterface $form, SubmissionInterface $submission, bool $statusMail): array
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
            ? array_filter($this->invoices->forOrder($order), static fn (InvoiceInterface $document): bool => $document->getType() === InvoiceType::CreditNote)
            : [];
        $creditNote = $creditNotes === [] ? null : end($creditNotes);

        return [
            'invoiceUrl' => $invoice?->getType() === InvoiceType::Invoice ? $this->links->generate($invoice) : null,
            'creditNoteUrl' => $creditNote === null ? null : $this->links->generate($creditNote),
        ];
    }

    #[\Override]
    public function variableNames(FormInterface $form): array
    {
        return [];
    }

    #[\Override]
    public function variables(FormInterface $form, SubmissionInterface $submission, ReceiptInterface $receipt): array
    {
        return [];
    }
}
