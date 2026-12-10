<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Support\Payment;

use Symfony\Component\DependencyInjection\ServiceLocator;
use Yiggle\Hive\Form\Application\FieldType\FieldTypeRegistry;
use Yiggle\Hive\Form\Application\Pricing\FormPrices;
use Yiggle\Hive\Form\Domain\FieldType\FieldTypeRegistryInterface;
use Yiggle\Hive\Payment\Application\FormCharges;
use Yiggle\Hive\Payment\Application\FormPaymentProfile;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;

/**
 * Wires the payment profile with the charges it reads, as the container does.
 */
final class PaymentProfiles
{
    public static function of(FormPaymentSettingsRepositoryInterface $settings, ?FieldTypeRegistryInterface $fieldTypes = null): FormPaymentProfile
    {
        return new FormPaymentProfile($settings, self::charges($settings, $fieldTypes));
    }

    public static function charges(FormPaymentSettingsRepositoryInterface $settings, ?FieldTypeRegistryInterface $fieldTypes = null): FormCharges
    {
        return new FormCharges(new FormPrices($fieldTypes ?? new FieldTypeRegistry(new ServiceLocator([]))), $settings);
    }
}
