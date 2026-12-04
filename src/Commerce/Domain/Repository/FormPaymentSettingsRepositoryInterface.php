<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Domain\Repository;

use Yiggle\FormWizardBundle\Commerce\Domain\Model\PaymentSettings;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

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
     * Persists the settings; the caller flushes.
     */
    public function save(WizardFormInterface $form, PaymentSettings $settings): void;
}
