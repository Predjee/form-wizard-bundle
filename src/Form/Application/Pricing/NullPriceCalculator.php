<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Pricing;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceipt;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;

/**
 * @internal Core default while commerce is disabled: every submission is free, so the receipt is empty.
 */
final readonly class NullPriceCalculator implements PriceCalculatorInterface
{
    #[\Override]
    public function getReceipt(WizardFormInterface $form, array $submittedData): WizardReceiptInterface
    {
        return new WizardReceipt([], 0);
    }
}
