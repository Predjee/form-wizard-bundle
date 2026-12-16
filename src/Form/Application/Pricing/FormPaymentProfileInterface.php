<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Pricing;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * Answered by the money contexts; `NoPaymentProfile` while none is loaded.
 *
 * @internal
 */
interface FormPaymentProfileInterface
{
    public function offersPrices(): bool;

    public function offersPayments(): bool;

    /**
     * On questions, as a fixed amount or as order lines.
     */
    public function costsMoney(FormInterface $form): bool;

    public function collectsPayment(FormInterface $form): bool;

    /**
     * ISO 4217.
     */
    public function currency(FormInterface $form): string;

    public function showsReceipt(FormInterface $form): bool;

    /**
     * A seller outside tax is never asked about it.
     */
    public function chargesTax(): bool;

    /**
     * True when the form may sell to businesses, so prices may be entered excluding tax.
     */
    public function sellsToBusinesses(FormInterface $form): bool;
}
