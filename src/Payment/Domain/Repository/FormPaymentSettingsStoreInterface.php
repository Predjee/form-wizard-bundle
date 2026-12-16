<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;

/**
 * @internal
 */
interface FormPaymentSettingsStoreInterface extends FormPaymentSettingsRepositoryInterface
{
    public function anySendsInvoices(): bool;

    /**
     * Apart from the shop settings.
     */
    public function anyHasOwnCustomersAbroad(): bool;

    /**
     * Apart from the shop settings.
     */
    public function anyHasOwnBusinessBuyers(): bool;

    /**
     * Null when no form, or forms in different currencies, take codes.
     */
    public function discountCodeCurrency(): ?string;

    /**
     * The caller flushes.
     */
    public function save(FormInterface $form, PaymentSettings $settings): void;
}
