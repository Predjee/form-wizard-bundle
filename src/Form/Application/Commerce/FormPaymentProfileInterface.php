<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Commerce;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * What the core needs to know about the payment setup of a form, answered by the commerce module. Read it
 * through CommerceFeature, which also respects `yiggle_form_wizard.commerce.enabled`.
 *
 * @internal
 */
interface FormPaymentProfileInterface
{
    public function collectsPayment(WizardFormInterface $form): bool;

    /**
     * ISO 4217 code that prices of the form are shown in.
     */
    public function currency(WizardFormInterface $form): string;

    public function showsReceipt(WizardFormInterface $form): bool;
}
