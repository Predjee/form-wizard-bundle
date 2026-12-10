<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Mollie\Api\MollieApiClient;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Yiggle\Hive\Commerce\Application\Admin\CommerceActivityLogInterface;
use Yiggle\Hive\Commerce\Application\Admin\DiscountListQueryInterface;
use Yiggle\Hive\Commerce\Application\Admin\Inbox\RefundedSubmissionsInterface;
use Yiggle\Hive\Commerce\Application\Admin\Shop\ShopSettingsAlertInterface;
use Yiggle\Hive\Commerce\Application\Discount\DiscountHolderInterface;
use Yiggle\Hive\Commerce\Application\Export\LatestPaymentStatusesInterface;
use Yiggle\Hive\Commerce\Application\Invoice\InvoiceLinkGeneratorInterface;
use Yiggle\Hive\Commerce\Application\Invoice\InvoiceRendererInterface;
use Yiggle\Hive\Commerce\Application\Order\OrderBook;
use Yiggle\Hive\Commerce\Application\Order\OrdersOfSubmissionsInterface;
use Yiggle\Hive\Commerce\Application\OrderLine\AsOrderLineSource;
use Yiggle\Hive\Commerce\Application\Payment\AsPaymentProvider;
use Yiggle\Hive\Commerce\Application\Payment\FormPaymentProfile;
use Yiggle\Hive\Commerce\Application\Payment\PaymentCompletionGate;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderRegistry;
use Yiggle\Hive\Commerce\Application\Payment\PaymentProviderRegistryInterface;
use Yiggle\Hive\Commerce\Application\Payment\PaymentRetryUrlGeneratorInterface;
use Yiggle\Hive\Commerce\Application\Payment\WizardPaymentInitiator;
use Yiggle\Hive\Commerce\Application\Payment\WizardPaymentInitiatorInterface;
use Yiggle\Hive\Commerce\Application\Pricing\PriceCalculator;
use Yiggle\Hive\Commerce\Application\Tax\Official\OfficialTaxRateSourceInterface;
use Yiggle\Hive\Commerce\Application\Tax\SellerTaxProfileInterface;
use Yiggle\Hive\Commerce\Application\Tax\SellerTaxRatePercentages;
use Yiggle\Hive\Commerce\Application\Tax\StoredSellerTaxProfile;
use Yiggle\Hive\Commerce\Application\Tax\TaxRateResolver;
use Yiggle\Hive\Commerce\Application\Tax\TaxRateResolverInterface;
use Yiggle\Hive\Commerce\Application\Tax\VatNumberRegistryInterface;
use Yiggle\Hive\Commerce\Domain\Event\CreditNoteIssuedEvent;
use Yiggle\Hive\Commerce\Domain\Event\InvoiceIssuedEvent;
use Yiggle\Hive\Commerce\Domain\Repository\DiscountCodeRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\DiscountCodeSeriesRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\InvoiceRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\RefundRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\ShopSettingsRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\SubmissionPaymentRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\TaxRateEntryRepositoryInterface;
use Yiggle\Hive\Commerce\Domain\Repository\TaxRateFindingRepositoryInterface;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\DiscountCodeRepository;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\DiscountCodeSeriesRepository;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\DiscountListQuery;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\FormPaymentSettingsRepository;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\InvoiceRepository;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\OrderRepository;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\RefundRepository;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\ShopSettingsRepository;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\SubmissionPaymentRepository;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\TaxRateEntryRepository;
use Yiggle\Hive\Commerce\Infrastructure\Doctrine\TaxRateFindingRepository;
use Yiggle\Hive\Commerce\Infrastructure\Dompdf\PdfInvoiceRenderer;
use Yiggle\Hive\Commerce\Infrastructure\Fake\FakePaymentController;
use Yiggle\Hive\Commerce\Infrastructure\Fake\FakePaymentProvider;
use Yiggle\Hive\Commerce\Infrastructure\Maker\MakeWizardOrderLineSource;
use Yiggle\Hive\Commerce\Infrastructure\Maker\MakeWizardPaymentProvider;
use Yiggle\Hive\Commerce\Infrastructure\Mollie\MollieClientFactory;
use Yiggle\Hive\Commerce\Infrastructure\Mollie\MollieProvider;
use Yiggle\Hive\Commerce\Infrastructure\Scheduler\TaxRateCheckTasks;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Activity\SuluCommerceActivityLog;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\NonEuVatCountryValuesProvider;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\PaymentProviderValuesProvider;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Search\AdminInvoiceIndexListener;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\Search\AdminInvoiceReindexProvider;
use Yiggle\Hive\Commerce\Infrastructure\Sulu\SellerCountryValuesProvider;
use Yiggle\Hive\Commerce\Infrastructure\Symfony\InvoiceLinkGenerator;
use Yiggle\Hive\Commerce\Infrastructure\Symfony\PaymentRetryUrlGenerator;
use Yiggle\Hive\Commerce\Infrastructure\Symfony\ShopSettingsAlertMailer;
use Yiggle\Hive\Commerce\Infrastructure\Tedb\TedbTaxRateSource;
use Yiggle\Hive\Commerce\Infrastructure\Twig\HtmlInvoiceRenderer;
use Yiggle\Hive\Commerce\Infrastructure\Vies\ViesVatNumberRegistry;
use Yiggle\Hive\Commerce\UserInterface\Controller\Admin\DiscountFormAccess;
use Yiggle\Hive\Commerce\UserInterface\Discount\SessionDiscountHolder;
use Yiggle\Hive\Form\Application\Commerce\FormPaymentProfileInterface;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Application\Pricing\TaxRatePercentagesInterface;
use Yiggle\Hive\Shared\Infrastructure\Compat\FormWizardNames;
use Yiggle\Hive\Submission\Application\Completion\CompletionGateInterface;
use Yiggle\Hive\Submission\Application\Receipt\StoredReceiptsInterface;

/*
 * Commerce module: prices, receipts, discounts and payments. Registers nothing while
 * yiggle_hive.commerce.enabled is false, so the core never has to know the module exists.
 */
return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    /**
     * @var array{
     *     enable_sulu: bool,
     *     commerce: array{
     *         enabled: bool,
     *         payment: array{mollie: array{enabled: ?bool, api_key: ?string, webhook_url_base: ?string}, fake: array{enabled: ?bool}},
     *         discount_codes: array{max_codes_per_run: int},
     *         invoices: array{keep_years: int},
     *         tax_rate_check: array{enabled: bool},
     *     },
     * } $config
     */
    $config = $builder->getParameter('yiggle_hive.config');
    $commerce = $config['commerce'];
    $builder->setParameter('yiggle_hive.commerce.enabled', $commerce['enabled']);
    $builder->setParameter('yiggle_hive.commerce.discount_codes.max_codes_per_run', $commerce['discount_codes']['max_codes_per_run']);
    $builder->setParameter('yiggle_hive.commerce.invoices.keep_years', $commerce['invoices']['keep_years']);
    $builder->setParameter('yiggle_hive.commerce.tax_rate_check.enabled', $commerce['enabled'] && $commerce['tax_rate_check']['enabled']);
    $payment = $commerce['payment'];
    $fakeEnabled = $commerce['enabled'] && ($payment['fake']['enabled'] ?? (bool) $builder->getParameter('kernel.debug'));

    $builder->setParameter('yiggle_hive.routing.module_directories', $commerce['enabled'] ? [
        'website' => [
            '@YiggleHiveBundle/src/Commerce/UserInterface/Controller/Website/',
            ...($fakeEnabled ? ['@YiggleHiveBundle/src/Commerce/Infrastructure/Fake/'] : []),
        ],
        'admin' => ['@YiggleHiveBundle/src/Commerce/UserInterface/Controller/Admin/'],
    ] : []);

    if (! $commerce['enabled']) {
        return;
    }

    // Null decides at runtime: the API key is usually an env placeholder, which is never empty at compile time.
    $builder->setParameter('yiggle_hive.payment.mollie.enabled', $payment['mollie']['enabled']);
    $builder->setParameter('yiggle_hive.payment.mollie.api_key', $payment['mollie']['api_key']);
    $builder->setParameter('yiggle_hive.payment.mollie.webhook_url_base', $payment['mollie']['webhook_url_base']);

    // Symfony matches attributes by the name written in the host class, so the old names are registered as well.
    foreach (FormWizardNames::withOldNames(AsPaymentProvider::class) as $attributeName) {
        $builder->registerAttributeForAutoconfiguration(
            $attributeName,
            static function (ChildDefinition $definition, AsPaymentProvider $attribute): void {
                $definition->addTag(AsPaymentProvider::TAG, [
                    'alias' => $attribute->alias,
                ]);
            }
        );
    }

    foreach (FormWizardNames::withOldNames(AsOrderLineSource::class) as $attributeName) {
        $builder->registerAttributeForAutoconfiguration(
            $attributeName,
            static function (ChildDefinition $definition, AsOrderLineSource $attribute): void {
                $definition->addTag(AsOrderLineSource::TAG, [
                    'key' => $attribute->key,
                    'kind' => $attribute->kind,
                ]);
            }
        );
    }

    $services = $container->services();

    $services->defaults()
        ->autowire()
        ->autoconfigure();

    // Providers (Fake, Mollie), the maker and the Sulu admin parts have their own conditional registration.
    $services->load('Yiggle\\Hive\\Commerce\\', '../../src/Commerce/')
        ->exclude([
            __DIR__ . '/../../src/Commerce/Application/Admin/Message/',
            __DIR__ . '/../../src/Commerce/Application/Admin/MessageHandler/',
            __DIR__ . '/../../src/Commerce/Domain/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Fake/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Mollie/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Scheduler/TaxRateCheckTasks.php',
            __DIR__ . '/../../src/Commerce/Infrastructure/Maker/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Sulu/',
            __DIR__ . '/../../src/Commerce/Infrastructure/Symfony/AsPaymentProvider.php',
            __DIR__ . '/../../src/Commerce/Infrastructure/Symfony/OrderLineSourceKindsPass.php',
            __DIR__ . '/../../src/Commerce/UserInterface/Controller/Admin/',
        ]);

    $services->set(PaymentProviderRegistry::class)->public();

    $services->alias(PaymentProviderRegistryInterface::class, PaymentProviderRegistry::class);
    $services->alias(FormPaymentProfileInterface::class, FormPaymentProfile::class);
    $services->alias(PriceCalculatorInterface::class, PriceCalculator::class);
    $services->alias(WizardPaymentInitiatorInterface::class, WizardPaymentInitiator::class);
    $services->alias(PaymentRetryUrlGeneratorInterface::class, PaymentRetryUrlGenerator::class);
    $services->alias(DiscountCodeRepositoryInterface::class, DiscountCodeRepository::class);
    $services->alias(DiscountCodeSeriesRepositoryInterface::class, DiscountCodeSeriesRepository::class);
    $services->alias(DiscountListQueryInterface::class, DiscountListQuery::class);
    $services->alias(DiscountHolderInterface::class, SessionDiscountHolder::class);
    $services->alias(FormPaymentSettingsRepositoryInterface::class, FormPaymentSettingsRepository::class);
    $services->alias(SubmissionPaymentRepositoryInterface::class, SubmissionPaymentRepository::class);
    $services->alias(LatestPaymentStatusesInterface::class, SubmissionPaymentRepository::class);
    $services->alias(RefundedSubmissionsInterface::class, SubmissionPaymentRepository::class);
    $services->alias(CompletionGateInterface::class, PaymentCompletionGate::class);
    $services->alias(OrderRepositoryInterface::class, OrderRepository::class);
    $services->alias(InvoiceRepositoryInterface::class, InvoiceRepository::class);
    $services->alias(RefundRepositoryInterface::class, RefundRepository::class);
    $services->alias(InvoiceLinkGeneratorInterface::class, InvoiceLinkGenerator::class);
    $services->alias(InvoiceRendererInterface::class, PdfInvoiceRenderer::isAvailable() ? PdfInvoiceRenderer::class : HtmlInvoiceRenderer::class);
    $services->alias(OrdersOfSubmissionsInterface::class, OrderRepository::class);
    $services->alias(StoredReceiptsInterface::class, OrderBook::class);
    $services->alias(TaxRateEntryRepositoryInterface::class, TaxRateEntryRepository::class);
    $services->alias(TaxRateFindingRepositoryInterface::class, TaxRateFindingRepository::class);
    $services->alias(OfficialTaxRateSourceInterface::class, TedbTaxRateSource::class);

    if ($commerce['tax_rate_check']['enabled'] && interface_exists(\Symfony\Component\Scheduler\ScheduleProviderInterface::class)) {
        $services->set(TaxRateCheckTasks::class);
    }
    $services->alias(TaxRateResolverInterface::class, TaxRateResolver::class);
    $services->alias(ShopSettingsRepositoryInterface::class, ShopSettingsRepository::class);
    $services->alias(SellerTaxProfileInterface::class, StoredSellerTaxProfile::class);
    $services->alias(ShopSettingsAlertInterface::class, ShopSettingsAlertMailer::class);
    $services->alias(TaxRatePercentagesInterface::class, SellerTaxRatePercentages::class);
    $services->alias(VatNumberRegistryInterface::class, ViesVatNumberRegistry::class);

    if ($config['enable_sulu']) {
        $services->load(
            'Yiggle\\Hive\\Commerce\\Infrastructure\\Sulu\\',
            '../../src/Commerce/Infrastructure/Sulu/'
        )->exclude(__DIR__ . '/../../src/Commerce/Infrastructure/Sulu/Search/');

        if ($builder->hasExtension('sulu_search')) {
            $services->set(AdminInvoiceReindexProvider::class)
                ->tag('cmsig_seal.reindex_provider');
            $services->set(AdminInvoiceIndexListener::class)
                ->arg('$messageBus', service('sulu_message_bus'))
                ->tag('kernel.event_listener', [
                    'event' => InvoiceIssuedEvent::class,
                    'method' => 'onIssued',
                ])
                ->tag('kernel.event_listener', [
                    'event' => CreditNoteIssuedEvent::class,
                    'method' => 'onIssued',
                ])
                ->tag('doctrine.event_listener', [
                    'event' => 'preRemove',
                ])
                ->tag('doctrine.event_listener', [
                    'event' => 'postFlush',
                ]);
        }
        $services->load(
            'Yiggle\\Hive\\Commerce\\UserInterface\\Controller\\Admin\\',
            '../../src/Commerce/UserInterface/Controller/Admin/'
        );
        // Admin writes are messages on Sulu's bus, which only exists with Sulu.
        $services->load(
            'Yiggle\\Hive\\Commerce\\Application\\Admin\\MessageHandler\\',
            '../../src/Commerce/Application/Admin/MessageHandler/'
        );

        $services->alias(CommerceActivityLogInterface::class, SuluCommerceActivityLog::class);
        $services->set(DiscountFormAccess::class);

        $services->get(PaymentProviderValuesProvider::class)->public();
        $services->get(SellerCountryValuesProvider::class)->public();
        $services->get(NonEuVatCountryValuesProvider::class)->public();
    }

    $providers = $container->services();

    if ($fakeEnabled) {
        $providers
            ->set(FakePaymentProvider::class)
            ->autowire()
            ->arg('$uriSigner', service('yiggle_hive.uri_signer'))
            ->tag(AsPaymentProvider::TAG, [
                'alias' => FakePaymentProvider::ALIAS,
            ]);
        $providers
            ->set(FakePaymentController::class)
            ->autowire()
            ->autoconfigure()
            ->tag('controller.service_arguments');
    }

    if (class_exists(MollieApiClient::class)) {
        $providers->set('yiggle_hive.mollie_client', MollieApiClient::class)
            ->factory([MollieClientFactory::class, 'create'])
            ->arg('$apiKey', param('yiggle_hive.payment.mollie.api_key'));

        $providers->set(MollieProvider::class)
            ->autowire()
            ->arg('$mollie', service('yiggle_hive.mollie_client'))
            ->arg('$enabled', param('yiggle_hive.payment.mollie.enabled'))
            ->arg('$webhookUrlBase', param('yiggle_hive.payment.mollie.webhook_url_base'))
            ->arg('$apiKey', param('yiggle_hive.payment.mollie.api_key'))
            ->tag(AsPaymentProvider::TAG, [
                'alias' => MollieProvider::ALIAS,
                'label' => 'Mollie',
            ]);
    }

    if (class_exists(\Symfony\Bundle\MakerBundle\Maker\AbstractMaker::class)) {
        $providers->set(MakeWizardPaymentProvider::class)->tag('maker.command');
        $providers->set(MakeWizardOrderLineSource::class)->tag('maker.command');
    }
};
