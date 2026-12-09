<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Commerce;

use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Commerce\Application\Payment\FormCharges;
use Yiggle\Hive\Commerce\Application\Payment\FormPaymentProfile;
use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Form\Application\FieldType\WizardFieldTypeRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPrices;
use Yiggle\Hive\Form\Domain\FieldType\WizardFieldTypeRegistryInterface;

/**
 * Wires the payment profile with the charges it reads, as the container does.
 */
final class PaymentProfiles
{
    public static function of(FormPaymentSettingsRepositoryInterface $settings, ?WizardFieldTypeRegistryInterface $fieldTypes = null): FormPaymentProfile
    {
        return new FormPaymentProfile($settings, self::charges($settings, $fieldTypes));
    }

    public static function charges(FormPaymentSettingsRepositoryInterface $settings, ?WizardFieldTypeRegistryInterface $fieldTypes = null): FormCharges
    {
        return new FormCharges(new FormPrices($fieldTypes ?? new WizardFieldTypeRegistry(new ServiceLocator([]))), $settings);
    }
}
