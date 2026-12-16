<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;

/**
 * Payment settings per form; the form itself does not know them.
 *
 * @api
 * @use-only
 */
interface FormPaymentSettingsRepositoryInterface
{
    /**
     * The stored settings, or the defaults when the form has none yet: online through the payment provider when exactly
     * one is enabled, offline otherwise.
     */
    public function settingsFor(FormInterface $form): PaymentSettings;
}
