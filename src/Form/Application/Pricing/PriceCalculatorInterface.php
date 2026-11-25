<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Pricing;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Form\Domain\Receipt\WizardReceiptInterface;
use Yiggle\FormWizardBundle\Tools\PHPStan\Types;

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
