<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Receipt;

use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Shared\Domain\Types;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The receipt of a placed submission: the stored lines, or a recalculation from the current form for submissions
 * placed before receipts were stored and for samples that were never placed.
 *
 * @internal
 * @phpstan-import-type SubmittedData from Types
 */
final readonly class SubmissionReceipts
{
    public function __construct(
        private PriceCalculatorInterface $prices,
        private StoredReceiptsInterface $stored = new NoStoredReceipts(),
    ) {
    }

    /**
     * @param SubmittedData $visibleData the submission's answers on visible fields, used for the recalculation
     * @param array<string, ReceiptInterface>|null $storedBatch the result of `storedOf()` for a batch that
     *     holds this submission; null looks the stored receipt up on its own
     */
    public function of(SubmissionInterface $submission, array $visibleData, ?array $storedBatch = null): ReceiptInterface
    {
        $stored = $storedBatch === null ? $this->stored->find($submission) : $storedBatch[$submission->getUuid()] ?? null;

        return $stored ?? $this->prices->getReceipt($submission->getForm(), $visibleData);
    }

    /**
     * @param list<SubmissionInterface> $submissions
     *
     * @return array<string, ReceiptInterface>
     */
    public function storedOf(array $submissions): array
    {
        return $this->stored->findAll($submissions);
    }
}
