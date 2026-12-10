<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Commerce;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * What the core needs to know about the payment setup of a form, answered by the commerce module. Read it
 * through CommerceFeature, which also respects `yiggle_hive.commerce.enabled`.
 *
 * @internal
 */
interface FormPaymentProfileInterface
{
    /**
     * True when the form has prices: on its questions, a fixed amount or order lines.
     */
    public function costsMoney(FormInterface $form): bool;

    /**
     * True when the form costs money and visitors pay it online.
     */
    public function collectsPayment(FormInterface $form): bool;

    /**
     * ISO 4217 code that prices of the form are shown in.
     */
    public function currency(FormInterface $form): string;

    public function showsReceipt(FormInterface $form): bool;
}
