<?php

declare(strict_types=1);

namespace Yiggle\Hive\Commerce\Domain\Repository;

use Yiggle\Hive\Commerce\Domain\Model\PaymentSettings;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * Payment settings per form; the form itself does not know them.
 *
 * @api
 * @use-only
 */
interface FormPaymentSettingsRepositoryInterface
{
    /**
     * The stored settings, or the defaults (no payment) when the form has none yet.
     */
    public function settingsFor(WizardFormInterface $form): PaymentSettings;

    /**
     * Whether a form that takes payment sends invoices.
     */
    public function anySendsInvoices(): bool;

    /**
     * Persists the settings; the caller flushes.
     */
    public function save(WizardFormInterface $form, PaymentSettings $settings): void;
}
