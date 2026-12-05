<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Webhook;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\InvoiceType;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Webhook\Application\Payload\WebhookSubmissionFieldsInterface;

/**
 * `submission.invoiceNumber` and `submission.creditNoteNumber`: the latest of each, null when none was issued.
 *
 * @internal
 */
final readonly class InvoiceWebhookFields implements WebhookSubmissionFieldsInterface
{
    public function __construct(
        private InvoiceRepositoryInterface $invoices,
    ) {
    }

    #[\Override]
    public function fields(WizardSubmissionInterface $submission): array
    {
        $numbers = [
            InvoiceType::Invoice->value => null,
            InvoiceType::CreditNote->value => null,
        ];
        foreach ($this->invoices->forSubmissions([$submission->getUuid()])[$submission->getUuid()] ?? [] as $invoice) {
            $numbers[$invoice->getType()->value] = $invoice->getNumber();
        }

        return [
            'invoiceNumber' => $numbers[InvoiceType::Invoice->value],
            'creditNoteNumber' => $numbers[InvoiceType::CreditNote->value],
        ];
    }
}
