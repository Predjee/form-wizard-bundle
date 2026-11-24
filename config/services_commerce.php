<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Yiggle\FormWizardBundle\Application\Contract\FormPaymentProfileInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\FormPaymentProfile;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistry;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\PaymentRetryUrlGeneratorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiator;
use Yiggle\FormWizardBundle\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Pricing\PriceCalculator;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\DiscountCodeRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\FormPaymentSettingsRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Doctrine\SubmissionPaymentRepository;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Symfony\PaymentRetryUrlGenerator;
use Yiggle\FormWizardBundle\Form\Application\Pricing\PriceCalculatorInterface;

/*
 * Commerce module: prices, receipts, discounts and payments. Imported only when
 * yiggle_form_wizard.commerce.enabled is true; Sulu, Mollie and the fake provider have their own imports.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // Providers (Fake, Mollie), the maker and the Sulu admin parts have their own conditional registration.
    $services->load('Yiggle\\FormWizardBundle\\Commerce\\', '../src/Commerce/')
        ->exclude([
            __DIR__ . '/../src/Commerce/Domain/',
            __DIR__ . '/../src/Commerce/Infrastructure/Fake/',
            __DIR__ . '/../src/Commerce/Infrastructure/Mollie/',
            __DIR__ . '/../src/Commerce/Infrastructure/Maker/',
            __DIR__ . '/../src/Commerce/Infrastructure/Sulu/',
            __DIR__ . '/../src/Commerce/UserInterface/Controller/Admin/',
        ]);

    $services->set(PaymentProviderRegistry::class)->public();

    $services->alias(PaymentProviderRegistryInterface::class, PaymentProviderRegistry::class);
    $services->alias(FormPaymentProfileInterface::class, FormPaymentProfile::class);
    $services->alias(PriceCalculatorInterface::class, PriceCalculator::class);
    $services->alias(WizardPaymentInitiatorInterface::class, WizardPaymentInitiator::class);
    $services->alias(PaymentRetryUrlGeneratorInterface::class, PaymentRetryUrlGenerator::class);
    $services->alias(DiscountCodeRepositoryInterface::class, DiscountCodeRepository::class);
    $services->alias(FormPaymentSettingsRepositoryInterface::class, FormPaymentSettingsRepository::class);
    $services->alias(SubmissionPaymentRepositoryInterface::class, SubmissionPaymentRepository::class);
};
