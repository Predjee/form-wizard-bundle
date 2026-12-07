<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Pricing;

use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Form\Domain\Receipt\WizardReceiptInterface;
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
    public function getReceipt(WizardFormInterface $form, array $submittedData): WizardReceiptInterface;
}
