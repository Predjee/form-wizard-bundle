<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Discount;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Flow\SubmittedDataProcessorInterface;
use Yiggle\FormWizardBundle\Submission\Application\Flow\SubmittedDataRejected;

/**
 * Stores the discount a typed code gave instead of the code, see DiscountResolver::snapshot(), and holds a single-use
 * code for the visitor. A typed code that no longer works is refused rather than silently dropped, so nobody pays
 * more than the receipt they saw.
 *
 * @internal
 */
final readonly class DiscountSnapshotProcessor implements SubmittedDataProcessorInterface
{
    public function __construct(
        private DiscountResolver $discounts,
        private DiscountCodeHolds $holds,
    ) {
    }

    #[\Override]
    public function process(WizardFormInterface $form, array $submittedData): array
    {
        $snapshot = $this->discounts->snapshot($form, $submittedData);
        if ($this->discounts->acceptsCodes($form) && $this->typedCode($submittedData) && ! $this->hasDiscount($snapshot)) {
            throw new SubmittedDataRejected(DiscountResolver::INVALID_MESSAGE);
        }

        return $this->holds->hold($snapshot);
    }

    /**
     * @param array<string, array<string, mixed>> $submittedData
     */
    private function typedCode(array $submittedData): bool
    {
        foreach ($submittedData as $stepData) {
            $code = $stepData[DiscountResolver::CODE_FIELD] ?? null;
            if (\is_string($code) && trim($code) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, array<string, mixed>> $submittedData
     */
    private function hasDiscount(array $submittedData): bool
    {
        return array_any($submittedData, fn (array $stepData): bool => \array_key_exists(DiscountResolver::SNAPSHOT, $stepData));
    }
}
