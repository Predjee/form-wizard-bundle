<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\FormWizardBundle\Application\Commerce\Contract\DiscountCodeRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Commerce\Contract\PaymentRetryUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Application\Commerce\Contract\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Application\Commerce\Payment\PaymentProviderRegistry;
use Yiggle\FormWizardBundle\Application\Commerce\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Application\Commerce\Payment\WizardPaymentInitiator;
use Yiggle\FormWizardBundle\Application\Commerce\Pricing\PriceCalculator;
use Yiggle\FormWizardBundle\Application\Contract\PriceCalculatorInterface;
use Yiggle\FormWizardBundle\Infrastructure\Commerce\Persistence\DiscountCodeRepository;
use Yiggle\FormWizardBundle\Presentation\Web\Commerce\Security\PaymentRetryUrlGenerator;

/*
 * Commerce module: prices, receipts, discounts and payments. Imported only when
 * yiggle_form_wizard.commerce.enabled is true; Sulu, Mollie and the fake provider have their own imports.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\FormWizardBundle\\Application\\Commerce\\', '../src/Application/Commerce/');
    $services->load('Yiggle\\FormWizardBundle\\Infrastructure\\Commerce\\', '../src/Infrastructure/Commerce/')
        ->exclude([
            __DIR__ . '/../src/Infrastructure/Commerce/Payment/',
            __DIR__ . '/../src/Infrastructure/Commerce/Sulu/',
        ]);
    $services->load('Yiggle\\FormWizardBundle\\Presentation\\Web\\Commerce\\', '../src/Presentation/Web/Commerce/');

    $services->set(PaymentProviderRegistry::class)
        ->arg('$providers', tagged_iterator('yiggle_form_wizard.payment_provider'))
        ->public();

    $services->alias(PaymentProviderRegistryInterface::class, PaymentProviderRegistry::class);
    $services->alias(PriceCalculatorInterface::class, PriceCalculator::class);
    $services->alias(WizardPaymentInitiatorInterface::class, WizardPaymentInitiator::class);
    $services->alias(PaymentRetryUrlGeneratorInterface::class, PaymentRetryUrlGenerator::class);
    $services->alias(DiscountCodeRepositoryInterface::class, DiscountCodeRepository::class);
};
