<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Form\Application\Pricing\FormPrices;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;

/**
 * @internal
 */
final readonly class FormCharges
{
    public function __construct(
        private FormPrices $prices,
        private FormPaymentSettingsRepositoryInterface $settings,
        private OrderLineSourceRegistry $lineSources = new OrderLineSourceRegistry(),
    ) {
    }

    public function costsMoney(FormInterface $form): bool
    {
        return $this->pricedBesidesFixedAmount($form) || self::positive($this->settings->settingsFor($form)->getFixedAmount());
    }

    /**
     * The browser adds the fixed amount being typed to this.
     */
    public function pricedBesidesFixedAmount(FormInterface $form): bool
    {
        return $this->prices->onFields($form) || $this->lineSources->servesKind($form->getKind());
    }

    public function collectsOnline(FormInterface $form): bool
    {
        return $this->settings->settingsFor($form)->getPaymentMode() === PaymentMode::Online && $this->costsMoney($form);
    }

    private static function positive(?string $amount): bool
    {
        return $amount !== null && is_numeric($amount) && (float) $amount > 0;
    }
}
