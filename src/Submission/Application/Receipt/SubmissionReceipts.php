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
     */
    public function of(WizardSubmissionInterface $submission, array $visibleData): WizardReceiptInterface
    {
        return $this->stored->find($submission) ?? $this->prices->getReceipt($submission->getForm(), $visibleData);
    }
}
