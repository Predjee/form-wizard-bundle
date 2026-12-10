<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Form\Application\Commerce\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;

/**
 * @internal
 */
final readonly class FormPaymentProfile implements FormPaymentProfileInterface
{
    public function __construct(
        private FormPaymentSettingsRepositoryInterface $settings,
        private FormCharges $charges,
    ) {
    }

    #[\Override]
    public function costsMoney(FormInterface $form): bool
    {
        return $this->charges->costsMoney($form);
    }

    #[\Override]
    public function collectsPayment(FormInterface $form): bool
    {
        return $this->charges->collectsOnline($form);
    }

    #[\Override]
    public function currency(FormInterface $form): string
    {
        return $this->settings->settingsFor($form)->getCurrency();
    }

    #[\Override]
    public function showsReceipt(FormInterface $form): bool
    {
        return $this->settings->settingsFor($form)->getShowReceipt();
    }
}
