<?php

declare(strict_types=1);

namespace Yiggle\Hive\Pricing\Application\Webhook;

use Yiggle\Hive\Form\Domain\Condition\ConditionEvaluatorInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptLine;
use Yiggle\Hive\Notification\Application\Webhook\Payload\WebhookPayloadContributorInterface;
use Yiggle\Hive\Submission\Application\Receipt\SubmissionReceipts;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * `submission.currency`, `submission.totalMinor` and the `receipt` section of the webhook payload.
 *
 * @internal
 */
final readonly class PriceWebhookContributor implements WebhookPayloadContributorInterface
{
    public function __construct(
        private ConditionEvaluatorInterface $conditions,
        private SubmissionReceipts $receipts,
    ) {
    }

    #[\Override]
    public function submissionFields(SubmissionInterface $submission): array
    {
        return [
            'currency' => $submission->getCurrency(),
            'totalMinor' => $submission->getTotalAmountMinor() ?? $this->receipt($submission)->getTotalMinor(),
        ];
    }

    #[\Override]
    public function sections(SubmissionInterface $submission): array
    {
        $receipt = $this->receipt($submission);

        return [
            'receipt' => [
                'currency' => $receipt->getCurrency(),
                'lines' => array_map(static fn (ReceiptLine $line): array => [
                    'label' => $line->label,
                    'description' => $line->description,
                    'group' => $line->groupTitle,
                    'item' => $line->itemTitle,
                    'amountMinor' => $line->amountMinor,
                ], $receipt->getLines()),
                'subtotalMinor' => $receipt->getSubtotalMinor(),
                'vat' => array_map(static fn (array $vat): array => [
                    'rate' => $vat['rate']->isExempt() ? 'exempt' : $vat['rate']->getPercentage(),
                    'category' => $vat['rate']->category->value,
                    'jurisdiction' => $vat['rate']->jurisdiction->code(),
                    'scheme' => $vat['rate']->scheme->value,
                    'name' => $vat['rate']->taxName,
                    'netMinor' => $vat['net'],
                    'vatMinor' => $vat['vat'],
                ], $receipt->getVatBreakdown()),
                'totalMinor' => $receipt->getTotalMinor(),
            ],
        ];
    }

    private function receipt(SubmissionInterface $submission): ReceiptInterface
    {
        $data = $submission->getData();

        return $this->receipts->of($submission, $this->conditions->visibleFields($submission->getForm(), $data)->filter($data));
    }
}
