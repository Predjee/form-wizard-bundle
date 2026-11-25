<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Application\Discount;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Submission\Application\Flow\SubmittedDataProcessorInterface;

/**
 * Stores the discount a typed code gave instead of the code, see DiscountResolver::snapshot().
 *
 * @internal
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
