<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Discount;

use Yiggle\FormWizardBundle\Application\Contract\SubmittedDataProcessorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;

/**
 * Stores the discount a typed code gave instead of the code, see DiscountResolver::snapshot().
 */
final readonly class DiscountSnapshotProcessor implements SubmittedDataProcessorInterface
{
    public function __construct(
        private DiscountResolver $discounts,
    ) {
    }

    #[\Override]
    public function process(WizardFormInterface $form, array $submittedData): array
    {
        return $this->discounts->snapshot($form, $submittedData);
    }
}
