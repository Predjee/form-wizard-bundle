<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Webhook;

use Yiggle\Hive\Notification\Application\Webhook\Payload\WebhookSubmissionFieldsInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\WizardSubmissionInterface;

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
