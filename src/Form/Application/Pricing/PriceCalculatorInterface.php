<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Pricing;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Shared\Domain\Types;

/**
 * @phpstan-import-type SubmittedData from Types
 * @phpstan-import-type Config from Types
 *
 * @internal
 */
interface PriceCalculatorInterface
{
    /**
     * @param SubmittedData $submittedData
     */
    public function getReceipt(FormInterface $form, array $submittedData): ReceiptInterface;

    public function pricesFieldType(string $fieldType): bool;
}
