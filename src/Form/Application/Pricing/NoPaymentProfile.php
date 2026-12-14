<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Pricing;

use Yiggle\Hive\Form\Domain\Model\FormInterface;

/**
 * @internal Core default while no money context is loaded: nothing costs money.
 */
final readonly class NoPaymentProfile implements FormPaymentProfileInterface
{
    public const string CURRENCY = 'EUR';

    #[\Override]
    public function offersPrices(): bool
    {
        return false;
    }

    #[\Override]
    public function offersPayments(): bool
    {
        return false;
    }

    #[\Override]
    public function costsMoney(FormInterface $form): bool
    {
        return false;
    }

    #[\Override]
    public function collectsPayment(FormInterface $form): bool
    {
        return false;
    }

    #[\Override]
    public function currency(FormInterface $form): string
    {
        return self::CURRENCY;
    }

    #[\Override]
    public function showsReceipt(FormInterface $form): bool
    {
        return false;
    }

    #[\Override]
    public function chargesTax(): bool
    {
        return false;
    }

    #[\Override]
    public function sellsToBusinesses(FormInterface $form): bool
    {
        return false;
    }
}
