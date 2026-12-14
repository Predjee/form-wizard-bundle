<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Pricing;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * What the core needs to know about money, answered by the money contexts; `NoPaymentProfile` while none is loaded.
 *
 * @internal
 */
interface FormPaymentProfileInterface
{
    /**
     * True when forms can carry prices here.
     */
    public function offersPrices(): bool;

    /**
     * True when submissions can wait for an online payment here.
     */
    public function offersPayments(): bool;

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

    /**
     * True when the form shows a live receipt next to its steps.
     */
    public function showsReceipt(FormInterface $form): bool;

    /**
     * True when the seller charges tax; a seller outside tax is never asked about it.
     */
    public function chargesTax(): bool;

    /**
     * True when the form may sell to businesses, so prices may be entered excluding tax.
     */
    public function sellsToBusinesses(FormInterface $form): bool;
}
