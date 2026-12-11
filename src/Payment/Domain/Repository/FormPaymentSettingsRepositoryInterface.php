<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;

/**
 * Payment settings per form; the form itself does not know them.
 *
 * @api
 * @experimental
 * @use-only
 */
interface FormPaymentSettingsRepositoryInterface
{
    /**
     * The stored settings, or the defaults (no payment) when the form has none yet.
     */
    public function settingsFor(FormInterface $form): PaymentSettings;

    /**
     * Whether a form paid online sends invoices.
     */
    public function anySendsInvoices(): bool;

    /**
     * Whether a form sells something whose VAT abroad depends on the EU threshold: goods sent or digital services.
     */
    public function anySellsAcrossBorders(): bool;

    /**
     * Whether a form sells to customers abroad what a country outside the EU taxes once the seller is registered
     * there: digital services.
     */
    public function anySellsWhereRegisteredOutsideEu(): bool;

    /**
     * Persists the settings; the caller flushes.
     */
    public function save(FormInterface $form, PaymentSettings $settings): void;
}
