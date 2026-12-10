<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Pricing;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\Receipt;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;

/**
 * @internal Core default while commerce is disabled: every submission is free, so the receipt is empty.
 */
final readonly class NullPriceCalculator implements PriceCalculatorInterface
{
    #[\Override]
    public function getReceipt(FormInterface $form, array $submittedData): ReceiptInterface
    {
        return new Receipt([], 0);
    }

    #[\Override]
    public function pricesFieldType(string $fieldType): bool
    {
        return false;
    }
}
