<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Application\Receipt;

use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Shared\Domain\Types;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmissionInterface;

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
     * @param array<string, WizardReceiptInterface>|null $storedBatch the result of `storedOf()` for a batch that
     *     holds this submission; null looks the stored receipt up on its own
     */
    public function of(WizardSubmissionInterface $submission, array $visibleData, ?array $storedBatch = null): WizardReceiptInterface
    {
        $stored = $storedBatch === null ? $this->stored->find($submission) : $storedBatch[$submission->getUuid()] ?? null;

        return $stored ?? $this->prices->getReceipt($submission->getForm(), $visibleData);
    }

    /**
     * @param list<WizardSubmissionInterface> $submissions
     *
     * @return array<string, WizardReceiptInterface>
     */
    public function storedOf(array $submissions): array
    {
        return $this->stored->findAll($submissions);
    }
}
