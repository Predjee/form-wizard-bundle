<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Domain\Repository;

use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentSettings;

/**
 * The form itself does not know them.
 *
 * @api
 * @use-only
 */
interface FormPaymentSettingsRepositoryInterface
{
    /**
     * The defaults of a form without settings: online when exactly one provider is enabled, offline otherwise.
     */
    public function settingsFor(FormInterface $form): PaymentSettings;
}
