<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Commerce;

use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * What the core needs to know about the payment setup of a form, answered by the commerce module. Read it
 * through CommerceFeature, which also respects `yiggle_hive.commerce.enabled`.
 *
 * @internal
 */
interface FormPaymentProfileInterface
{
    /**
     * True when the form has prices: on its questions, a fixed amount or order lines (ADR 025).
     */
    public function costsMoney(WizardFormInterface $form): bool;

    /**
     * True when the form costs money and visitors pay it online.
     */
    public function collectsPayment(WizardFormInterface $form): bool;

    /**
     * ISO 4217 code that prices of the form are shown in.
     */
    public function currency(WizardFormInterface $form): string;

    public function showsReceipt(WizardFormInterface $form): bool;
}
