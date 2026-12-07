<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Pricing;

use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceipt;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;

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
