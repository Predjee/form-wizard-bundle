<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Yiggle\Hive\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\Hive\Shared\Application\RateLimit\RateLimitPolicy;
use Yiggle\Hive\Tax\Application\Official\OfficialTaxRateSourceInterface;
use Yiggle\Hive\Tax\Application\Regime\AsTaxRegime;
use Yiggle\Hive\Tax\Application\Regime\EuVat\VatNumberRegistryInterface;
use Yiggle\Hive\Tax\Application\SellerTaxProfileInterface;
use Yiggle\Hive\Tax\Application\SellerTaxRatePercentages;
use Yiggle\Hive\Tax\Application\StoredSellerTaxProfile;
use Yiggle\Hive\Tax\Domain\Repository\TaxRateEntryRepositoryInterface;
use Yiggle\Hive\Tax\Domain\Repository\TaxRateFindingRepositoryInterface;
use Yiggle\Hive\Tax\Infrastructure\Doctrine\TaxRateEntryRepository;
use Yiggle\Hive\Tax\Infrastructure\Doctrine\TaxRateFindingRepository;
use Yiggle\Hive\Tax\Infrastructure\EuVat\Vies\ViesVatNumberRegistry;
use Yiggle\Hive\Tax\Infrastructure\Scheduler\TaxRateCheckTasks;
use Yiggle\Hive\Tax\Infrastructure\Sulu\NonEuVatCountryValuesProvider;
use Yiggle\Hive\Tax\Infrastructure\Sulu\SellerCountryValuesProvider;
use Yiggle\Hive\Tax\Infrastructure\Tedb\TedbTaxRateSource;

/*
 * Tax context: tax rates, the official rate check, VAT numbers and the tax regimes around the neutral core in
 * Shared. Registers nothing while yiggle_hive.commerce.enabled is false.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /**
     * @var array{
     *     enable_sulu: bool,
     *     commerce: array{enabled: bool, tax_rate_check: array{enabled: bool}},
     *     spam_protection: array{interval: int, max_vat_checks: int},
     * } $config
     */
    $config = $builder->getParameter('yiggle_hive.config');
    $commerce = $config['commerce'];
    $builder->setParameter('yiggle_hive.commerce.tax_rate_check.enabled', $commerce['enabled'] && $commerce['tax_rate_check']['enabled']);
    if (! $commerce['enabled']) {
        return;
    }

    $builder->registerAttributeForAutoconfiguration(
        AsTaxRegime::class,
        static function (ChildDefinition $definition, AsTaxRegime $attribute): void {
            $definition->addTag(AsTaxRegime::TAG, [
                'alias' => $attribute->alias,
                'priority' => $attribute->priority,
            ]);
        }
    );

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    $services->load('Yiggle\\Hive\\Tax\\', '../../src/Tax/')
        ->exclude([
            __DIR__ . '/../../src/Tax/Application/Admin/Message/',
            __DIR__ . '/../../src/Tax/Application/Admin/MessageHandler/',
            __DIR__ . '/../../src/Tax/Domain/',
            __DIR__ . '/../../src/Tax/Infrastructure/Scheduler/TaxRateCheckTasks.php',
            __DIR__ . '/../../src/Tax/Infrastructure/Sulu/',
        ]);

    $services->alias(TaxRateEntryRepositoryInterface::class, TaxRateEntryRepository::class);
    $services->alias(TaxRateFindingRepositoryInterface::class, TaxRateFindingRepository::class);
    $services->alias(OfficialTaxRateSourceInterface::class, TedbTaxRateSource::class);
    $services->alias(SellerTaxProfileInterface::class, StoredSellerTaxProfile::class);
    $services->alias(TaxRatePercentagesInterface::class, SellerTaxRatePercentages::class);
    $services->alias(VatNumberRegistryInterface::class, ViesVatNumberRegistry::class);

    if ($commerce['tax_rate_check']['enabled'] && interface_exists(\Symfony\Component\Scheduler\ScheduleProviderInterface::class)) {
        $services->set(TaxRateCheckTasks::class);
    }

    $services->set(ViesVatNumberRegistry::LIMITER, RateLimiterFactory::class)
        ->args([
            RateLimitPolicy::of(ViesVatNumberRegistry::LIMITER, $config['spam_protection']['max_vat_checks'], $config['spam_protection']['interval']),
            service(RateLimitPolicy::STORAGE),
            service('lock.factory'),
        ]);

    if (! $config['enable_sulu']) {
        return;
    }

    $services->load('Yiggle\\Hive\\Tax\\Infrastructure\\Sulu\\', '../../src/Tax/Infrastructure/Sulu/');
    // Admin writes are messages on Sulu's bus, which only exists with Sulu.
    $services->load(
        'Yiggle\\Hive\\Tax\\Application\\Admin\\MessageHandler\\',
        '../../src/Tax/Application/Admin/MessageHandler/'
    );

    $services->get(SellerCountryValuesProvider::class)->public();
    $services->get(NonEuVatCountryValuesProvider::class)->public();
};
