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
 * The signed link to the order's invoice in the confirmation mail (`invoiceUrl`). Status mails go out before payment,
 * so they never have one.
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
        $order = $statusMail ? null : $this->orders->findBySubmission($submission);
        $invoice = $order === null ? null : $this->invoices->findByIssueKey($order, Invoice::INVOICE_KEY);

        return [
            'invoiceUrl' => $invoice?->getType() === InvoiceType::Invoice ? $this->links->generate($invoice) : null,
        ];
    }

    #[\Override]
    public function variables(WizardFormInterface $form, WizardSubmissionInterface $submission): array
    {
        return [];
    }
}
