<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Yiggle\FormWizardBundle\Application\Contract\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Domain\Model\WizardReceipt;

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
