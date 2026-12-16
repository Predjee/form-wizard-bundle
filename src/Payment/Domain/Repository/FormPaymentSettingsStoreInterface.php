<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;

/**
 * The payment settings as the bundle's admin stores them, and what the bundle asks across all forms.
 *
 * @internal
 */
interface FormPaymentSettingsStoreInterface extends FormPaymentSettingsRepositoryInterface
{
    /**
     * Whether any form sends invoices.
     */
    public function anySendsInvoices(): bool;

    /**
     * Whether a form has its own customers abroad, apart from the shop settings.
     */
    public function anyHasOwnCustomersAbroad(): bool;

    /**
     * Whether a form has its own buyers that include businesses, apart from the shop settings.
     */
    public function anyHasOwnBusinessBuyers(): bool;

    /**
     * The one currency every form with discount codes switched on charges in, or null when no form or forms in
     * different currencies take codes.
     */
    public function discountCodeCurrency(): ?string;

    /**
     * Persists the settings; the caller flushes.
     */
    public function save(FormInterface $form, PaymentSettings $settings): void;
}
