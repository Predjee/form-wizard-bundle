<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Webhook;

use Yiggle\Hive\Notification\Application\Webhook\Payload\WebhookPayloadContributorInterface;
use Yiggle\Hive\Ordering\Domain\Model\InvoiceType;
use Yiggle\Hive\Ordering\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * `submission.invoiceNumber` and `submission.creditNoteNumber`: the latest of each, null when none was issued.
 *
 * @internal
 */
final readonly class InvoiceWebhookFields implements WebhookPayloadContributorInterface
{
    public function __construct(
        private InvoiceRepositoryInterface $invoices,
    ) {
    }

    #[\Override]
    public function submissionFields(SubmissionInterface $submission): array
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

    #[\Override]
    public function sections(SubmissionInterface $submission): array
    {
        return [];
    }
}
