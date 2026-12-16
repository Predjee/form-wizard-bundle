<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Payment;

use Yiggle\Hive\Form\Application\OptionSource\OptionSourceRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPrices;
use Yiggle\Hive\Form\Application\Pricing\NullPriceCalculator;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Ordering\Application\OrderLine\OrderLineSourceRegistry;
use Yiggle\Hive\Payment\Application\FormCharges;
use Yiggle\Hive\Payment\Application\FormPaymentProfile;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Tax\Application\DefaultSellerTaxProfile;
use Yiggle\Hive\Tax\Application\FormSales;
use Yiggle\Hive\Tests\Support\Ordering\InMemoryShopSettings;

/**
 * Wires the payment profile with the charges it reads, as the container does.
 */
final class PaymentProfiles
{
    /**
     * @param PriceCalculatorInterface $prices which field types carry a price; none by default
     */
    public static function of(FormPaymentSettingsRepositoryInterface $settings, PriceCalculatorInterface $prices = new NullPriceCalculator()): FormPaymentProfile
    {
        return new FormPaymentProfile($settings, self::charges($settings, $prices), new FormSales($settings, new InMemoryShopSettings(), new OptionSourceRegistry(), new OrderLineSourceRegistry()), new DefaultSellerTaxProfile());
    }

    public static function charges(FormPaymentSettingsRepositoryInterface $settings, PriceCalculatorInterface $prices = new NullPriceCalculator()): FormCharges
    {
        return new FormCharges(new FormPrices($prices), $settings);
    }
}
