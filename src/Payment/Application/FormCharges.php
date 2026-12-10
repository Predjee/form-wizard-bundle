<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Application;

use Yiggle\Hive\Form\Application\Pricing\FormPrices;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;

/**
 * The two questions every commerce rule asks: does the form cost money, and is that money collected online.
 *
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

    public function costsMoney(WizardFormInterface $form): bool
    {
        return $this->pricedBesidesFixedAmount($form) || self::positive($this->settings->settingsFor($form)->getFixedAmount());
    }

    /**
     * Prices that do not depend on the *Payment* tab: the browser adds the fixed amount being typed to this.
     */
    public function pricedBesidesFixedAmount(WizardFormInterface $form): bool
    {
        return $this->prices->onFields($form) || $this->lineSources->servesKind($form->getKind());
    }

    public function collectsOnline(WizardFormInterface $form): bool
    {
        return $this->settings->settingsFor($form)->getPaymentMode() === PaymentMode::Online && $this->costsMoney($form);
    }

    private static function positive(?string $amount): bool
    {
        return $amount !== null && is_numeric($amount) && (float) $amount > 0;
    }
}
